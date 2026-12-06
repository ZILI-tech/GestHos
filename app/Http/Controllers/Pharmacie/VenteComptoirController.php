<?php

namespace App\Http\Controllers\Pharmacie;

use App\Http\Controllers\Controller;
use App\Models\MedicamentStock;
use App\Models\VenteComptoir;
use App\Services\AllergieService;
use App\Services\VenteComptoirService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Ventes au comptoir de la pharmacie : médicaments sans ordonnance, encaissés à la caisse puis remis au client.
 */
class VenteComptoirController extends Controller
{
    public function __construct(protected VenteComptoirService $ventes) {}

    public function index(Request $request): View
    {
        $q = VenteComptoir::with('facture', 'pharmacien')->latest();
        if ($request->filled('statut')) {
            $q->where('statut', $request->statut);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $q->where(fn ($qq) => $qq->where('numero', 'like', "%$s%")->orWhere('client_nom', 'like', "%$s%")->orWhere('client_telephone', 'like', "%$s%"));
        }
        $ventes = $q->paginate(20)->withQueryString();
        $stats = [
            'a_remettre' => VenteComptoir::where('statut', 'payee')->count(),
            'a_payer' => VenteComptoir::where('statut', 'a_payer')->count(),
            'jour' => (float) VenteComptoir::whereIn('statut', ['payee', 'remise'])->whereDate('payee_at', today())->sum('total'),
            'nb_jour' => VenteComptoir::whereIn('statut', ['payee', 'remise'])->whereDate('payee_at', today())->count(),
        ];

        return view('pharmacie.ventes.index', compact('ventes', 'stats'));
    }

    public function create(): View
    {
        // Médicaments réellement disponibles (lots non périmés), avec leur prix de vente
        $medicaments = MedicamentStock::with(['lots' => fn ($q) => $q->where('quantite', '>', 0)->whereDate('date_expiration', '>', today())])
            ->orderBy('nom_molecule')->get()
            ->map(fn (MedicamentStock $m) => ['id' => $m->id, 'nom' => $m->libelle(), 'prix' => (float) $m->prix_unitaire, 'dispo' => (int) $m->lots->sum('quantite'), 'molecule' => $m->nom_molecule])
            ->filter(fn ($m) => $m['dispo'] > 0)->values();

        return view('pharmacie.ventes.create', compact('medicaments'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_nom' => ['required', 'string', 'max:255'],
            'client_telephone' => ['nullable', 'string', 'max:30'],
            'allergies' => ['nullable', 'string', 'max:500'],
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.medicament_stock_id' => ['required', 'exists:medicament_stocks,id'],
            'lignes.*.quantite' => ['required', 'integer', 'min:1', 'max:1000'],
        ], [
            'client_nom.required' => 'Indiquez le nom du client.',
            'lignes.required' => 'Ajoutez au moins un médicament.',
            'lignes.*.medicament_stock_id.required' => 'Choisissez le médicament de chaque ligne.',
        ]);

        // Allergies signalées par le client : même contrôle qu'à la prescription, confirmation explicite
        $alertes = AllergieService::messages(app(AllergieService::class)->conflits(
            $data['allergies'] ?? null, MedicamentStock::whereIn('id', collect($data['lignes'])->pluck('medicament_stock_id'))->get()
        ));
        if ($alertes !== [] && ! $request->boolean('confirmer_allergie')) {
            return back()->withErrors(['allergie' => $alertes])->withInput();
        }

        try {
            $vente = $this->ventes->creer($data, array_values($data['lignes']), $request->user(), $alertes);
        } catch (RuntimeException $e) {
            return back()->withErrors(['lignes' => $e->getMessage()])->withInput();
        }

        return redirect()->route('pharmacie.ventes.show', $vente)->with('success', 'Vente '.$vente->numero.' préparée : '.$vente->client_nom
            .' règle '.number_format((float) $vente->total, 0, ',', ' ').' '.config('gesthos.devise').' à la caisse (facture '.$vente->facture->numero.'), puis revient chercher ses médicaments.');
    }

    public function show(VenteComptoir $vente): View
    {
        $vente->load('facture.lignes', 'facture.paiements.caissier', 'pharmacien', 'remisePar', 'annuleePar', 'mouvements.lot', 'mouvements.medicament');

        return view('pharmacie.ventes.show', compact('vente'));
    }

    public function remettre(Request $request, VenteComptoir $vente): RedirectResponse
    {
        try {
            $this->ventes->remettre($vente, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['vente' => $e->getMessage()]);
        }

        return back()->with('success', 'Médicaments remis à '.$vente->client_nom.'.');
    }

    public function annuler(Request $request, VenteComptoir $vente): RedirectResponse
    {
        $data = $request->validate(['motif' => ['nullable', 'string', 'max:255']]);
        try {
            $this->ventes->annuler($vente, $request->user(), $data['motif'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withErrors(['vente' => $e->getMessage()]);
        }

        return back()->with('success', 'Vente '.$vente->numero.' annulée : les médicaments sont revenus en stock.');
    }
}
