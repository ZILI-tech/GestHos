<?php

namespace App\Http\Controllers\Pharmacie;

use App\Http\Controllers\Controller;
use App\Models\MedicamentLot;
use App\Models\MedicamentStock;
use App\Models\MouvementStock;
use App\Models\Mutuelle;
use App\Models\Ordonnance;
use App\Notifications\EvenementDossier;
use App\Services\AllergieService;
use App\Services\FacturationService;
use App\Services\JournalService;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class PharmacieController extends Controller
{
    public function __construct(protected StockService $stock, protected JournalService $journal) {}

    public function dashboard(): View
    {
        $alerteJours = (int) config('gesthos.peremption_alerte_jours', 90);

        $ordonnances = Ordonnance::with('dossier.patient', 'medecin', 'lignes.medicament')
            ->whereIn('statut', ['en_attente', 'partielle'])->oldest()->get();

        $ruptures = MedicamentStock::where('qte_stock_centrale', '<=', 0)->orderBy('nom_molecule')->get();
        $sousSeuil = MedicamentStock::sousSeuil()->where('qte_stock_centrale', '>', 0)->orderBy('nom_molecule')->get();
        $perimes = MedicamentLot::with('medicament')->perimes()->orderBy('date_expiration')->get();
        $expirants = MedicamentLot::with('medicament')->expirantAvant($alerteJours)->orderBy('date_expiration')->limit(10)->get();
        $mouvements = MouvementStock::with('medicament', 'user')->latest()->limit(8)->get();

        $stats = [
            'references' => MedicamentStock::count(),
            'valeur_stock' => (float) MedicamentLot::query()->join('medicament_stocks', 'medicament_stocks.id', '=', 'medicament_lots.medicament_stock_id')
                ->where('medicament_lots.quantite', '>', 0)->selectRaw('SUM(medicament_lots.quantite * medicament_stocks.prix_unitaire) as v')->value('v'),
            'sorties_jour' => (int) MouvementStock::where('type_mouvement', 'sortie')->whereDate('created_at', today())->sum('quantite'),
        ];

        // Ventes au comptoir payées à la caisse : le client attend ses médicaments
        $ventesARemettre = \App\Models\VenteComptoir::where('statut', 'payee')->oldest('payee_at')->limit(6)->get();
        $ventesAPayer = \App\Models\VenteComptoir::where('statut', 'a_payer')->count();

        return view('pharmacie.dashboard', compact('ordonnances', 'ruptures', 'sousSeuil', 'perimes', 'expirants', 'mouvements', 'stats', 'alerteJours', 'ventesARemettre', 'ventesAPayer'));
    }

    public function ordonnances(Request $request): View
    {
        $q = Ordonnance::with('dossier.patient', 'medecin', 'lignes.medicament')->latest();
        if ($request->filled('statut')) {
            $q->where('statut', $request->statut);
        } else {
            $q->whereIn('statut', ['en_attente', 'partielle']);
        }
        $ordonnances = $q->paginate(20)->withQueryString();

        return view('pharmacie.ordonnances', compact('ordonnances'));
    }

    public function showOrdonnance(Ordonnance $ordonnance): View
    {
        $ordonnance->load('dossier.patient.mutuelle', 'dossier.bloc', 'medecin', 'pharmacien', 'allergieConfirmeePar', 'lignes.medicament.lots', 'lignes.medicament.mutuellesExcluantes', 'mouvements.lot');
        [$alertesLignes, $nonConfirmees] = $this->alertesAllergie($ordonnance);

        return view('pharmacie.ordonnance', compact('ordonnance', 'alertesLignes', 'nonConfirmees'));
    }

    /**
     * Allergies du patient comparées à chaque ligne : [alerte par ligne, alertes que le médecin n'a pas confirmées].
     *
     * @return array{0: array<int, array>, 1: list<string>}
     */
    protected function alertesAllergie(Ordonnance $ordonnance, ?array $lignesIds = null): array
    {
        $allergies = $ordonnance->dossier->patient->allergies;
        if (blank($allergies)) {
            return [[], []];
        }
        $service = app(AllergieService::class);
        $parLigne = [];
        foreach ($ordonnance->lignes as $l) {
            if ($lignesIds !== null && ! in_array($l->id, $lignesIds, true)) {
                continue;
            }
            if ($alertes = $service->pourMedicament($allergies, $l->medicament)) {
                $parLigne[$l->id] = $alertes;
            }
        }
        $messages = AllergieService::messages(array_merge([], ...array_values($parLigne)));

        return [$parLigne, array_values(array_diff($messages, $ordonnance->allergie_alertes ?? []))];
    }

    /** Délivrance FEFO d'une ordonnance (totale ou partielle). */
    public function delivrer(Request $request, Ordonnance $ordonnance): RedirectResponse
    {
        if (! $ordonnance->estEnAttente()) {
            return back()->withErrors(['statut' => 'Cette ordonnance n\'est plus en attente.']);
        }
        $data = $request->validate(['quantites' => ['required', 'array'], 'quantites.*' => ['nullable', 'integer', 'min:0']]);

        $ordonnance->load('lignes.medicament', 'dossier.patient');
        // Allergie que le médecin n'a pas confirmée : le pharmacien vérifie avec lui avant de délivrer
        $aDelivrer = collect($data['quantites'])->filter(fn ($q) => (int) $q > 0)->keys()->map(fn ($id) => (int) $id)->all();
        [, $nonConfirmees] = $this->alertesAllergie($ordonnance, $aDelivrer);
        if ($nonConfirmees !== [] && ! $request->boolean('verification_allergie')) {
            return back()->withErrors(['allergie' => 'Allergie du patient : '.implode(' ', $nonConfirmees).' Vérifiez avec le prescripteur, puis cochez la case de vérification pour délivrer.']);
        }
        if ($nonConfirmees !== []) {
            $this->journal->log('ordonnance.allergie_verifiee', 'Ordonnance #'.$ordonnance->id.' délivrée après vérification de l\'alerte d\'allergie avec le prescripteur : '.implode(' ', $nonConfirmees), $ordonnance->dossier);
        }

        $avant = $ordonnance->montantDelivre();
        $qteAvant = $ordonnance->lignes->sum('quantite_delivree');
        try {
            $this->stock->delivrerOrdonnance($ordonnance, $data['quantites'], $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['quantites' => $e->getMessage()]);
        }

        $ordonnance->refresh()->load('lignes.medicament', 'dossier.patient');
        $montant = $ordonnance->montantDelivre() - $avant;
        if ($ordonnance->lignes->sum('quantite_delivree') > $qteAvant) {
            $d = $ordonnance->dossier;
            app(FacturationService::class)->signalerCaisse($d, 'Médicaments à encaisser',
                $d->patient->name.' ('.$d->code_acces.') — ordonnance #'.$ordonnance->id.' délivrée par la pharmacie : '.FacturationService::montant(FacturationService::franc($montant)));
        }
        $ordonnance->dossier->patient->notify(EvenementDossier::pour($ordonnance->dossier, 'Médicaments délivrés', 'La pharmacie a préparé votre ordonnance #'.$ordonnance->id.'.', route('patient.dashboard'), 'success'));

        return redirect()->route('pharmacie.ordonnances.show', $ordonnance)->with('success', 'Ordonnance '.($ordonnance->statut === 'delivree' ? 'délivrée intégralement' : 'délivrée partiellement').' selon la règle FEFO.');
    }

    public function stocks(Request $request): View
    {
        $q = MedicamentStock::with('lots')->orderBy('nom_molecule');
        if ($request->filled('search')) {
            $s = $request->search;
            $q->where(fn ($qq) => $qq->where('nom_molecule', 'like', "%$s%")->orWhere('code_barre', 'like', "%$s%")->orWhere('categorie', 'like', "%$s%"));
        }
        if ($request->filtre === 'rupture') {
            $q->where('qte_stock_centrale', '<=', 0);
        } elseif ($request->filtre === 'seuil') {
            $q->sousSeuil();
        }
        $medicaments = $q->paginate(25)->withQueryString();

        return view('pharmacie.stocks', compact('medicaments'));
    }

    public function storeMedicament(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nom_molecule' => ['required', 'string', 'max:255'],
            'forme_dosage' => ['nullable', 'string', 'max:255'],
            'categorie' => ['nullable', 'string', 'max:60'],
            'code_barre' => ['nullable', 'string', 'max:40', 'unique:medicament_stocks,code_barre'],
            'seuil_alerte_rupture' => ['required', 'integer', 'min:0'],
            'prix_unitaire' => ['required', 'numeric', 'min:0'],
            'visibilite_medecin' => ['nullable', 'boolean'],
            'remboursable' => ['nullable', 'boolean'],
        ]);
        $data['visibilite_medecin'] = $request->boolean('visibilite_medecin', true);
        $data['remboursable'] = $request->boolean('remboursable', true);
        $m = MedicamentStock::create($data);
        $this->journal->log('pharmacie.reference', 'Nouvelle référence : '.$m->libelle());

        return redirect()->route('pharmacie.stocks.show', $m)->with('success', 'Référence créée. Ajoutez un premier lot.');
    }

    public function showMedicament(MedicamentStock $medicament): View
    {
        $medicament->load(['lots' => fn ($q) => $q->orderBy('date_expiration'), 'mouvements.user', 'mouvements.lot', 'mutuellesExcluantes']);
        $mutuelles = Mutuelle::actives()->get();

        return view('pharmacie.medicament', compact('medicament', 'mutuelles'));
    }

    public function updateMedicament(Request $request, MedicamentStock $medicament): RedirectResponse
    {
        $data = $request->validate([
            'nom_molecule' => ['required', 'string', 'max:255'],
            'forme_dosage' => ['nullable', 'string', 'max:255'],
            'categorie' => ['nullable', 'string', 'max:60'],
            'code_barre' => ['nullable', 'string', 'max:40', 'unique:medicament_stocks,code_barre,'.$medicament->id],
            'seuil_alerte_rupture' => ['required', 'integer', 'min:0'],
            'prix_unitaire' => ['required', 'numeric', 'min:0'],
        ]);
        $data['visibilite_medecin'] = $request->boolean('visibilite_medecin');
        $medicament->update($data);

        return back()->with('success', 'Référence mise à jour.');
    }

    // ------------------------------------------------------------------ Remboursement par les assurances

    /**
     * Tableau « médicaments × mutuelles » : le pharmacien coche ce que chaque mutuelle rembourse, et peut déclarer un
     * médicament non remboursable par aucune assurance (confort, cosmétique…).
     */
    public function remboursements(Request $request): View
    {
        $mutuelles = Mutuelle::actives()->get();
        $q = MedicamentStock::with('mutuellesExcluantes')->orderBy('nom_molecule');
        if ($request->filled('search')) {
            $s = $request->search;
            $q->where(fn ($qq) => $qq->where('nom_molecule', 'like', "%$s%")->orWhere('categorie', 'like', "%$s%")->orWhere('code_barre', 'like', "%$s%"));
        }
        if ($request->filtre === 'exclus') {
            $q->where(fn ($qq) => $qq->where('remboursable', false)->orWhereHas('mutuellesExcluantes'));
        }
        $medicaments = $q->paginate(30)->withQueryString();

        return view('pharmacie.remboursements', compact('mutuelles', 'medicaments'));
    }

    public function enregistrerRemboursements(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array'], 'ids.*' => ['integer'],
            'remboursable' => ['nullable', 'array'],
            'rembourse' => ['nullable', 'array'],
        ]);
        $mutuelles = Mutuelle::actives()->get();
        $changes = 0;
        foreach (MedicamentStock::with('mutuellesExcluantes')->whereIn('id', $data['ids'])->get() as $m) {
            $changes += $this->appliquerRemboursement($m, ! empty($data['remboursable'][$m->id]), (array) ($data['rembourse'][$m->id] ?? []), $mutuelles, $request->user());
        }

        return back()->with('success', $changes ? $changes.' médicament(s) mis à jour. Les nouvelles délivrances seront facturées en conséquence.' : 'Aucun changement.');
    }

    /** Remboursement d'un médicament, depuis sa fiche. */
    public function remboursement(Request $request, MedicamentStock $medicament): RedirectResponse
    {
        $request->validate(['rembourse' => ['nullable', 'array']]);
        $medicament->load('mutuellesExcluantes');
        $change = $this->appliquerRemboursement($medicament, $request->boolean('remboursable'), (array) $request->input('rembourse', []), Mutuelle::actives()->get(), $request->user());

        return back()->with('success', $change ? 'Remboursement mis à jour.' : 'Aucun changement.');
    }

    /**
     * Enregistre « remboursable » et les mutuelles qui ne remboursent pas ce médicament ($rembourse[mutuelle_id] coché =
     * remboursé). Un médicament déclaré non remboursable garde ses choix par mutuelle (ils reviennent s'il redevient
     * remboursable). Renvoie 1 si quelque chose a changé.
     */
    protected function appliquerRemboursement(MedicamentStock $m, bool $remboursable, array $rembourse, $mutuelles, $user): int
    {
        $details = [];
        if ($m->remboursable !== $remboursable) {
            $m->update(['remboursable' => $remboursable]);
            $details[] = $remboursable ? 'redevient remboursable' : 'non remboursable par toutes les assurances';
        }
        if ($remboursable) {
            $exclusAvant = $m->mutuellesExcluantes->pluck('id');
            foreach ($mutuelles as $mu) {
                $rembourseParMu = ! empty($rembourse[$mu->id]);
                if ($rembourseParMu && $exclusAvant->contains($mu->id)) {
                    $m->mutuellesExcluantes()->detach($mu->id);
                    $details[] = 'remboursé par '.$mu->nom;
                } elseif (! $rembourseParMu && ! $exclusAvant->contains($mu->id)) {
                    $m->mutuellesExcluantes()->attach($mu->id, ['created_by' => $user->id]);
                    $details[] = 'non remboursé par '.$mu->nom;
                }
            }
        }
        if ($details) {
            $this->journal->log('pharmacie.remboursement', 'Remboursement de '.$m->libelle().' : '.implode(', ', $details), null, $user);
        }

        return $details ? 1 : 0;
    }

    public function storeLot(Request $request, MedicamentStock $medicament): RedirectResponse
    {
        $data = $request->validate([
            'numero_lot' => ['required', 'string', 'max:60'],
            'quantite' => ['required', 'integer', 'min:1'],
            'date_expiration' => ['required', 'date', 'after:today'],
            'prix_achat' => ['nullable', 'numeric', 'min:0'],
            'fournisseur' => ['nullable', 'string', 'max:255'],
        ]);
        $this->stock->entreeLot($medicament, $data, $request->user());

        return back()->with('success', 'Lot '.$data['numero_lot'].' réceptionné (+'.$data['quantite'].').');
    }

    public function destocker(Request $request, MedicamentStock $medicament): RedirectResponse
    {
        $data = $request->validate(['quantite' => ['required', 'integer', 'min:1'], 'motif' => ['required', 'string', 'max:255']]);
        try {
            $this->stock->sortirFefo($medicament, $data['quantite'], $data['motif'], null, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['quantite' => $e->getMessage()]);
        }
        $this->journal->log('pharmacie.sortie', 'Déstockage manuel : '.$data['quantite'].' × '.$medicament->nom_molecule.' — '.$data['motif']);

        return back()->with('success', 'Déstockage FEFO effectué.');
    }

    public function retirerPerime(Request $request, MedicamentLot $lot): RedirectResponse
    {
        if (! $lot->estPerime()) {
            return back()->withErrors(['lot' => 'Ce lot n\'est pas périmé.']);
        }
        $this->stock->retirerPerime($lot, $request->user());

        return back()->with('success', 'Lot périmé retiré du stock.');
    }

    public function ajusterLot(Request $request, MedicamentLot $lot): RedirectResponse
    {
        $data = $request->validate(['quantite' => ['required', 'integer', 'min:0'], 'motif' => ['required', 'string', 'max:255']]);
        $this->stock->ajusterLot($lot, $data['quantite'], $data['motif'], $request->user());

        return back()->with('success', 'Inventaire ajusté.');
    }

    public function mouvements(Request $request): View
    {
        $q = MouvementStock::with('medicament', 'lot', 'user', 'ordonnance', 'venteComptoir')->latest();
        if ($request->filled('type')) {
            $q->where('type_mouvement', $request->type);
        }
        $mouvements = $q->paginate(30)->withQueryString();

        return view('pharmacie.mouvements', compact('mouvements'));
    }

    public function peremptions(): View
    {
        $alerteJours = (int) config('gesthos.peremption_alerte_jours', 90);
        $perimes = MedicamentLot::with('medicament')->perimes()->orderBy('date_expiration')->get();
        $expirants = MedicamentLot::with('medicament')->expirantAvant($alerteJours)->orderBy('date_expiration')->get();

        return view('pharmacie.peremptions', compact('perimes', 'expirants', 'alerteJours'));
    }
}
