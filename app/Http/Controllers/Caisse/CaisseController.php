<?php

namespace App\Http\Controllers\Caisse;

use App\Enums\StatutDossier;
use App\Http\Controllers\Controller;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\Mutuelle;
use App\Models\Paiement;
use App\Models\SessionCaisse;
use App\Services\FacturationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class CaisseController extends Controller
{
    public function __construct(protected FacturationService $facturation) {}

    public function dashboard(): View
    {
        $caissier = auth()->user();
        $session = $caissier->sessionsCaisse()->where('statut', 'ouverte')->latest('ouverte_at')->first();
        $session?->load('paiements.facture.dossier.patient', 'paiements.facture.venteComptoir');

        $aFacturer = $this->requeteTableauDeBord()->with('patient.mutuelle', 'bloc', 'medecin')
            ->orderByRaw('a_facturer_depuis IS NULL')->orderBy('statut_medical_at')->limit(10)->get();

        $impayees = Facture::with('dossier.patient', 'venteComptoir', 'emetteur')->impayees()->latest('emise_at')->limit(10)->get();
        // Ventes au comptoir à encaisser : toujours toutes affichées (le client attend au guichet)
        $impayees = $impayees->merge(Facture::with('venteComptoir', 'emetteur')->impayees()->whereNull('dossier_id')->whereNotIn('id', $impayees->pluck('id'))->get());

        $stats = [
            'encaisse_jour' => (float) Paiement::whereDate('created_at', today())->sum('montant'),
            'factures_jour' => Facture::whereDate('emise_at', today())->count(),
            'impayees' => Facture::impayees()->count(),
            'reste_du' => (float) Facture::impayees()->selectRaw('SUM(reste_a_charge - montant_paye) as r')->value('r'),
            'a_facturer' => $this->requeteTableauDeBord()->count(),
        ];

        return view('caisse.dashboard', compact('caissier', 'session', 'aFacturer', 'impayees', 'stats'));
    }

    /** Tableau de bord : soins terminés jamais facturés + dossiers déjà facturés avec de nouveaux actes. */
    protected function requeteTableauDeBord()
    {
        return Dossier::query()->where(fn ($q) => $q
            ->where(fn ($q) => $q->statut(StatutDossier::GueriSuivi, StatutDossier::GueriLibere, StatutDossier::Decede, StatutDossier::Clos)
                ->whereDoesntHave('factures', fn ($f) => $f->whereIn('statut', ['emise', 'partielle', 'payee'])))
            ->orWhere(fn ($q) => $q->whereNotNull('a_facturer_depuis')
                ->whereHas('factures', fn ($f) => $f->where('statut', '!=', 'annulee'))));
    }

    public function ouvrirSession(Request $request): RedirectResponse
    {
        $data = $request->validate(['fond_initial' => ['required', 'numeric', 'min:0']]);
        try {
            $this->facturation->ouvrirSession($request->user(), (float) $data['fond_initial']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['fond_initial' => $e->getMessage()]);
        }

        return back()->with('success', 'Session de caisse ouverte.');
    }

    public function fermerSession(Request $request): RedirectResponse
    {
        $session = $request->user()->sessionsCaisse()->where('statut', 'ouverte')->latest('ouverte_at')->first();
        if (! $session) {
            return back()->withErrors(['montant_compte' => 'Aucune session ouverte.']);
        }
        $data = $request->validate(['montant_compte' => ['required', 'numeric', 'min:0'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $this->facturation->fermerSession($session, (float) $data['montant_compte'], $data['notes'] ?? null, $request->user());

        return redirect()->route('caisse.sessions.show', $session)->with('success', 'Caisse fermée. Voici le récapitulatif de la session.');
    }

    public function sessions(): View
    {
        $sessions = SessionCaisse::with('caissier')->withCount('paiements')->latest('ouverte_at')->paginate(20);

        return view('caisse.sessions', compact('sessions'));
    }

    public function showSession(SessionCaisse $session): View
    {
        $session->load('caissier', 'paiements.facture.dossier.patient', 'paiements.facture.venteComptoir');

        return view('caisse.session', compact('session'));
    }

    public function aFacturer(): View
    {
        // Dossiers jamais facturés, et dossiers déjà facturés auxquels des actes ont été ajoutés depuis
        $dossiers = Dossier::with(['patient.mutuelle', 'bloc', 'medecin', 'ordonnances.lignes', 'examens',
            'factures' => fn ($q) => $q->where('statut', '!=', 'annulee')->orderBy('id')])
            ->statut(StatutDossier::EnCours, StatutDossier::GueriSuivi, StatutDossier::GueriLibere, StatutDossier::Decede, StatutDossier::Clos)
            ->where(fn ($q) => $q->whereNotNull('a_facturer_depuis')
                ->orWhereDoesntHave('factures', fn ($f) => $f->whereIn('statut', ['emise', 'partielle', 'payee'])))
            ->orderByRaw('a_facturer_depuis IS NULL')
            ->orderByRaw("FIELD(statut, 'gueri_libere','gueri_suivi','decede','clos','en_cours')")
            ->orderBy('statut_medical_at')->paginate(20);

        return view('caisse.a-facturer', compact('dossiers'));
    }

    public function facturer(Request $request, Dossier $dossier): RedirectResponse
    {
        if (! $dossier->taken_at) {
            return back()->withErrors(['dossier' => 'Aucun acte médical à facturer pour ce dossier.']);
        }
        $existante = $dossier->factures()->where('statut', '!=', 'annulee')->orderBy('id')->first();
        $totalAvant = (float) ($existante?->total ?? 0);
        $evenementsAvant = $existante?->evenements()->count() ?? 0;
        $facture = $this->facturation->genererPourDossier($dossier, $request->user());

        if (! $existante) {
            $message = 'Facture '.$facture->numero.' générée.';
        } elseif ($facture->evenements()->count() === $evenementsAvant) {
            $message = 'Rien de nouveau à facturer : tous les actes du dossier figurent déjà sur la facture '.$facture->numero.'.';
        } else {
            $ecart = (float) $facture->total - $totalAvant;
            $message = 'Facture '.$facture->numero.' mise à jour : '.($ecart >= 0 ? '+' : '').FacturationService::montant($ecart)
                .' de nouveaux actes. Reste à payer : '.FacturationService::montant($facture->resteDu()).'.';
        }

        return redirect()->route('caisse.factures.show', $facture)->with('success', $message);
    }

    public function factures(Request $request): View
    {
        $q = Facture::with('dossier.patient', 'venteComptoir')->latest('emise_at');
        if ($request->filled('statut')) {
            $q->where('statut', $request->statut);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $q->where(fn ($qq) => $qq->where('numero', 'like', "%$s%")->orWhereHas('dossier.patient', fn ($p) => $p->where('name', 'like', "%$s%"))
                ->orWhereHas('venteComptoir', fn ($v) => $v->where('client_nom', 'like', "%$s%")->orWhere('numero', 'like', "%$s%")));
        }
        $factures = $q->paginate(20)->withQueryString();

        return view('caisse.factures', compact('factures'));
    }

    public function showFacture(Facture $facture): View
    {
        $facture->load('dossier.patient', 'dossier.bloc', 'dossier.medecin', 'venteComptoir.pharmacien', 'lignes', 'paiements.caissier', 'emetteur', 'assuranceSaisiePar', 'evenements.user', 'mutuelle');
        $session = auth()->user()->sessionsCaisse()->where('statut', 'ouverte')->latest('ouverte_at')->first();
        $assurances = $this->assurancesConnues();
        $mutuelles = Mutuelle::actives()->get();
        if ($facture->mutuelle && ! $mutuelles->contains($facture->mutuelle)) {
            $mutuelles->push($facture->mutuelle); // mutuelle désactivée depuis : reste affichée sur sa facture
        }
        $tiersPayant = $this->donneesTiersPayant($facture, $mutuelles);

        return view('caisse.facture', compact('facture', 'session', 'assurances', 'mutuelles', 'tiersPayant'));
    }

    /**
     * Données du calcul en direct du formulaire de tiers-payant : lignes (catégorie, montant, médicament), taux de chaque
     * mutuelle et médicaments de la facture qu'elle ne rembourse pas.
     */
    protected function donneesTiersPayant(Facture $facture, $mutuelles): array
    {
        $lignes = $facture->lignes->sortBy(fn ($l) => [($l->ajoutee_at ?? $facture->emise_at)?->timestamp ?? 0, $l->id])->values();
        $medicaments = $lignes->pluck('medicament_id')->filter()->unique()->values();
        $nonRemboursables = $medicaments->isEmpty() ? collect() : \App\Models\MedicamentStock::whereIn('id', $medicaments)->where('remboursable', false)->pluck('id');
        $exclusions = $medicaments->isEmpty() ? collect() : \Illuminate\Support\Facades\DB::table('mutuelle_medicament_exclus')
            ->whereIn('medicament_stock_id', $medicaments)->get()->groupBy('mutuelle_id');

        return [
            'lignes' => $lignes->map(fn ($l) => ['c' => $l->categorieAssurance(), 'm' => (float) $l->montant, 'med' => $l->medicament_id,
                'lot' => ($l->ajoutee_at ?? $facture->emise_at)?->format('Y-m-d H:i:s') ?? ''])->all(),
            'nonRemboursables' => $nonRemboursables->map(fn ($id) => (int) $id)->values()->all(),
            'mutuelles' => $mutuelles->mapWithKeys(fn (Mutuelle $m) => [(string) $m->id => [
                'nom' => $m->nom, 'taux' => $m->taux(),
                'exclus' => ($exclusions->get($m->id) ?? collect())->pluck('medicament_stock_id')->map(fn ($id) => (int) $id)->values()->all(),
            ]])->all(),
            'montants' => collect(Mutuelle::CATEGORIES)->map(fn ($l, $c) => (float) $lignes->filter(fn ($x) => $x->categorieAssurance() === $c)->sum('montant'))->all(),
        ];
    }

    /**
     * Tiers-payant : choix de la mutuelle (taux par catégorie repris de « Tarifs & réglages », ajustables) ou assurance
     * saisie librement, puis part par catégorie, taux unique ou montant fixe.
     */
    public function assurance(Request $request, Facture $facture): RedirectResponse
    {
        $data = $request->validate([
            'assurance_choix' => ['nullable', 'string', 'max:20'],
            'assurance_nom' => ['nullable', 'string', 'max:255'],
            'numero_assurance' => ['nullable', 'string', 'max:60'],
            'assurance_mode' => ['required', 'in:taux,montant,categories'],
            'assurance_valeur' => ['nullable', 'numeric', 'min:0', $request->input('assurance_mode') === 'taux' ? 'max:100' : 'max:999999999'],
            'taux' => ['nullable', 'array'],
            'taux.*' => ['nullable', 'integer', 'min:0', 'max:100'],
        ], [
            'assurance_valeur.max' => 'Le taux de prise en charge ne peut pas dépasser 100 %.',
            'taux.*.max' => 'Un taux de prise en charge ne peut pas dépasser 100 %.',
            'taux.*.integer' => 'Les taux se saisissent en pourcentages entiers.',
        ]);
        // « » = pas d'assurance ; un identifiant = mutuelle configurée ; « autre » (ou champ absent) = nom saisi librement
        $choix = (string) ($data['assurance_choix'] ?? 'autre');
        $mutuelle = ctype_digit($choix) ? Mutuelle::find((int) $choix) : null;
        if (ctype_digit($choix) && ! $mutuelle) {
            return back()->withErrors(['assurance_valeur' => 'Cette mutuelle n\'existe plus.'])->withInput();
        }
        $nom = $request->has('assurance_choix') && $choix === '' ? null : ($mutuelle?->nom ?? ($data['assurance_nom'] ?? null));
        $mode = $data['assurance_mode'];
        if (filled($nom) && $mode !== 'categories' && ! isset($data['assurance_valeur'])) {
            return back()->withErrors(['assurance_valeur' => 'Indiquez la part prise en charge par l\'assurance.'])->withInput();
        }

        try {
            $this->facturation->appliquerAssurance(
                $facture, $nom, $data['numero_assurance'] ?? null,
                $mode, (float) ($data['assurance_valeur'] ?? 0), $request->user(), $request->boolean('memoriser'),
                array_map(fn ($t) => $t ?? 0, $data['taux'] ?? []), $mutuelle?->id
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['assurance_valeur' => $e->getMessage()])->withInput();
        }

        return back()->with('success', 'Tiers-payant mis à jour : reste à charge du patient recalculé.');
    }

    /** Noms d'assurances déjà rencontrés (aide à la saisie). */
    protected function assurancesConnues()
    {
        return Facture::whereNotNull('assurance_nom')->where('assurance_nom', '!=', '')->distinct()->pluck('assurance_nom')
            ->merge(\App\Models\User::whereNotNull('assurance_nom')->where('assurance_nom', '!=', '')->distinct()->pluck('assurance_nom'))
            ->map(fn ($n) => trim($n))->unique()->sort()->values();
    }

    public function encaisser(Request $request, Facture $facture): RedirectResponse
    {
        $session = $request->user()->sessionsCaisse()->where('statut', 'ouverte')->latest('ouverte_at')->first();
        if (! $session) {
            return back()->withErrors(['montant' => 'Ouvrez une session de caisse avant d\'encaisser.']);
        }
        $data = $request->validate([
            'montant' => ['required', 'integer', 'min:1'],
            'mode' => ['required', 'in:especes,carte,mobile_money,cheque,virement'],
            'reference' => ['nullable', 'string', 'max:80'],
        ], ['montant.integer' => 'Le montant se saisit en francs entiers (sans centimes).']);
        try {
            $paiement = $this->facturation->encaisser($facture, $session, (float) $data['montant'], $data['mode'], $data['reference'] ?? null, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['montant' => $e->getMessage()]);
        }

        return redirect()->route('caisse.recus.show', $paiement)->with('success', 'Paiement enregistré. Reçu '.$paiement->numero_recu.' prêt à imprimer.');
    }

    public function recu(Paiement $paiement): View
    {
        $paiement->load('facture.dossier.patient', 'facture.venteComptoir', 'facture.lignes', 'caissier');

        return view('caisse.recu', compact('paiement'));
    }
}
