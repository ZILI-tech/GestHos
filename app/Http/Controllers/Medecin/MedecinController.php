<?php

namespace App\Http\Controllers\Medecin;

use App\Enums\Role;
use App\Enums\StatutDossier;
use App\Http\Controllers\Controller;
use App\Models\DemandeExamen;
use App\Models\Dossier;
use App\Models\ExamenCatalogue;
use App\Models\Lit;
use App\Models\MedicamentStock;
use App\Models\Ordonnance;
use App\Models\RendezVous;
use App\Models\User;
use App\Notifications\EvenementDossier;
use App\Services\AllergieService;
use App\Services\FacturationService;
use App\Services\HospitalisationService;
use App\Services\JournalService;
use App\Services\OrdonnanceService;
use App\Services\RendezVousService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;
use RuntimeException;

class MedecinController extends Controller
{
    public function __construct(protected JournalService $journal) {}

    /** Tableau de bord chronologique : file d'attente priorisée du bloc + patients en cours. */
    public function dashboard(): View
    {
        $medecin = auth()->user();
        $bloc = $medecin->bloc;

        $fileAttente = Dossier::with('patient', 'symptomes')
            ->statut(StatutDossier::Oriente)
            ->when($bloc, fn ($q) => $q->where('bloc_id', $bloc->id))
            ->priorise()->get();

        $mesPatients = Dossier::with('patient', 'bloc')
            ->where('medecin_id', $medecin->id)
            ->statut(StatutDossier::EnCours)
            ->orderBy('taken_at')->get();

        $enSuivi = Dossier::with('patient')
            ->where('medecin_id', $medecin->id)
            ->statut(StatutDossier::GueriSuivi)
            ->orderBy('prochain_rdv')->limit(6)->get();

        $rdvJour = RendezVous::with('dossier.patient')->where('statut', 'prevu')
            ->whereHas('dossier', fn ($q) => $q->where('medecin_id', $medecin->id))
            ->whereBetween('date_prevue', [today(), today()->endOfDay()])->orderBy('date_prevue')->get();
        $rdvAbsents = RendezVous::with('dossier.patient')->where('statut', 'manque')
            ->whereHas('dossier', fn ($q) => $q->where('medecin_id', $medecin->id)->where('statut', '!=', StatutDossier::Clos->value))
            ->orderByDesc('date_prevue')->limit(10)->get();

        $resultatsRecents = DemandeExamen::with('dossier.patient')
            ->where('medecin_id', $medecin->id)->where('statut', 'publiee')
            ->where('publiee_at', '>=', now()->subDay())
            ->latest('publiee_at')->limit(5)->get();

        $stats = [
            'attente' => $fileAttente->count(),
            'en_cours' => $mesPatients->count(),
            'traites_jour' => Dossier::where('medecin_id', $medecin->id)->whereDate('statut_medical_at', today())
                ->statut(StatutDossier::GueriSuivi, StatutDossier::GueriLibere, StatutDossier::Decede, StatutDossier::Clos)->count(),
            'garde' => $medecin->gardeEnCours(),
        ];

        return view('medecin.dashboard', compact('medecin', 'bloc', 'fileAttente', 'mesPatients', 'enSuivi', 'resultatsRecents', 'stats', 'rdvJour', 'rdvAbsents'));
    }

    public function patients(Request $request): View
    {
        $q = Dossier::with('patient', 'bloc')->where('medecin_id', auth()->id())->latest('taken_at');
        if ($request->filled('statut')) {
            $q->where('statut', $request->statut);
        }
        $dossiers = $q->paginate(20)->withQueryString();

        return view('medecin.patients', compact('dossiers'));
    }

    /** Dossier de sortie imprimable, à signer par le médecin traitant une fois les soins terminés. */
    public function imprimer(Dossier $dossier): View
    {
        abort_unless($dossier->medecin_id === auth()->id() || auth()->user()->isSuperAdmin(), 403, 'Seul le médecin traitant accède au dossier de sortie.');
        $dossier->load('patient', 'symptomes', 'bloc', 'medecin', 'ordonnances.lignes.medicament', 'examens', 'signatures', 'observationsMedicales.medecin');
        $situation = app(FacturationService::class)->situationDossier($dossier);

        return view('dossiers.imprimer', compact('dossier', 'situation'));
    }

    public function show(Dossier $dossier): View
    {
        $dossier->load('patient', 'symptomes', 'bloc', 'medecin', 'constantes.auteur', 'ordonnances.lignes.medicament', 'ordonnances.medecin', 'ordonnances.modificateur', 'ordonnances.allergieConfirmeePar', 'observationsMedicales.medecin', 'rendezVous.communiquePar', 'examens.laborantin', 'journal.user', 'lit');
        $medicaments = MedicamentStock::visiblesMedecin()->orderBy('nom_molecule')->get();
        $confreres = User::role(Role::Medecin)->actifs()->where('id', '!=', auth()->id())->orderBy('name')->get();
        $litsLibres = $dossier->bloc ? Lit::with('categorie')->where('bloc_id', $dossier->bloc_id)->where('statut', 'libre')->orderBy('numero')->get() : collect();
        $antecedents = $dossier->patient->dossiers()->where('id', '!=', $dossier->id)->with('medecin')->latest()->limit(5)->get();
        $alertes = $this->alertesSecurite($dossier);
        // Médicaments concernés par une allergie du patient : signalés dans la liste et sous la ligne choisie
        $allergies = app(AllergieService::class);
        $alertesMedicaments = blank($dossier->patient->allergies) ? [] : $medicaments
            ->mapWithKeys(fn (MedicamentStock $m) => [$m->id => $allergies->pourMedicament($dossier->patient->allergies, $m)[0] ?? null])
            ->filter()->all();

        return view('dossiers.show', [
            'dossier' => $dossier, 'mode' => 'medecin', 'medicaments' => $medicaments, 'confreres' => $confreres,
            'litsLibres' => $litsLibres, 'antecedents' => $antecedents, 'alertes' => $alertes, 'catalogue' => ExamenCatalogue::pourFormulaire(),
            'alertesMedicaments' => $alertesMedicaments,
        ]);
    }

    /** Étape 6 : prise en charge → statut médical "En cours de traitement". */
    public function prendre(Dossier $dossier): RedirectResponse
    {
        if ($dossier->statut !== StatutDossier::Oriente) {
            return back()->withErrors(['statut' => 'Ce patient n\'est pas en attente de prise en charge.']);
        }
        $medecin = auth()->user();
        $dossier->update([
            'medecin_id' => $medecin->id,
            'statut' => StatutDossier::EnCours,
            'taken_at' => now(),
            'statut_medical_at' => now(),
            'bloc_id' => $dossier->bloc_id ?? $medecin->bloc_id,
        ]);
        $this->journal->log('statut.en_cours', 'Prise en charge par le Dr '.$medecin->name.' — statut : En cours de traitement', $dossier);
        $dossier->patient->notify(EvenementDossier::pour($dossier, 'Prise en charge', 'Le Dr '.$medecin->name.' vous prend en charge.', route('patient.dashboard'), 'success'));
        app(FacturationService::class)->signalerCaisse($dossier, 'Consultation à facturer', $dossier->patient->name.' ('.$dossier->code_acces.') pris en charge par le Dr '.$medecin->name.' — consultation '.FacturationService::montant((float) config('gesthos.tarif_consultation')));

        return redirect()->route('medecin.dossiers.show', $dossier)->with('success', 'Patient pris en charge.');
    }

    /**
     * Observation clinique et diagnostic datés : chaque consultation de suivi ajoute une entrée à la date choisie
     * (calendrier). Une entrée peut être corrigée par son auteur. Le dossier garde la plus récente pour les documents.
     */
    public function observations(Request $request, Dossier $dossier): RedirectResponse
    {
        $this->verifierMedecin($dossier);
        $data = $request->validate([
            'observation_id' => ['nullable', 'integer'],
            'date_observation' => ['nullable', 'date', 'before_or_equal:'.now()->addDay()->toDateTimeString()],
            'observations' => ['nullable', 'string', 'max:10000'],
            'diagnostic' => ['nullable', 'string', 'max:5000'],
            'code_cim' => ['nullable', 'string', 'max:20'],
            'libelle_cim' => ['nullable', 'string', 'max:255'],
        ]);
        if (blank($data['observations'] ?? null) && blank($data['diagnostic'] ?? null)) {
            return back()->withErrors(['observations' => 'Saisissez une observation ou un diagnostic.'])->withInput();
        }
        $valeurs = [
            'date_observation' => $data['date_observation'] ?? now(),
            'observations' => $data['observations'] ?? null, 'diagnostic' => $data['diagnostic'] ?? null,
            'code_cim' => $data['code_cim'] ?? null, 'libelle_cim' => $data['libelle_cim'] ?? null,
        ];

        if (filled($data['observation_id'] ?? null)) {
            $obs = $dossier->observationsMedicales()->findOrFail($data['observation_id']);
            if ($obs->medecin_id !== auth()->id() && ! auth()->user()->isSuperAdmin()) {
                return back()->withErrors(['observations' => 'Seul l\'auteur de cette observation peut la corriger.']);
            }
            $obs->update($valeurs);
            $message = 'Observation du '.$obs->date_observation->format('d/m/Y').' corrigée.';
        } else {
            $obs = $dossier->observationsMedicales()->create($valeurs + ['medecin_id' => auth()->id()]);
            $message = 'Observation du '.$obs->date_observation->format('d/m/Y à H:i').' enregistrée.';
        }

        // Le dossier reflète l'observation la plus récente (compte-rendu, impression, transfert)
        $derniere = $dossier->observationsMedicales()->first();
        $dossier->update($derniere->only(['observations', 'diagnostic', 'code_cim', 'libelle_cim']));
        $this->journal->log('dossier.observation', $message.(($data['code_cim'] ?? null) ? ' (CIM-11 '.$data['code_cim'].')' : ''), $dossier);

        return back()->with('success', $message);
    }

    public function constantes(Request $request, Dossier $dossier): RedirectResponse
    {
        $this->verifierMedecin($dossier, true);
        $data = $request->validate([
            'tension_systolique' => ['nullable', 'integer', 'min:40', 'max:300'],
            'tension_diastolique' => ['nullable', 'integer', 'min:20', 'max:200'],
            'temperature' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'pouls' => ['nullable', 'integer', 'min:20', 'max:250'],
            'glycemie' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'saturation' => ['nullable', 'integer', 'min:50', 'max:100'],
            'poids' => ['nullable', 'numeric', 'min:0.5', 'max:400'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        if (! array_filter($data, fn ($v) => $v !== null && $v !== '')) {
            return back()->withErrors(['note' => 'Renseignez au moins une constante.']);
        }
        $dossier->constantes()->create($data + ['user_id' => auth()->id()]);
        $this->journal->log('dossier.constantes', 'Constantes vitales relevées', $dossier);

        return back()->with('success', 'Constantes enregistrées.');
    }

    /** Prescription : l'ordonnance est transmise automatiquement à la pharmacie. */
    public function ordonnance(Request $request, Dossier $dossier): RedirectResponse
    {
        $this->verifierMedecin($dossier);
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.medicament_stock_id' => ['required', 'exists:medicament_stocks,id'],
            'lignes.*.quantite' => ['required', 'integer', 'min:1', 'max:1000'],
            'lignes.*.posologie' => ['nullable', 'string', 'max:255'],
            'lignes.*.duree' => ['nullable', 'string', 'max:60'],
        ]);

        // Allergies du patient : même molécule, même famille ou allergie croisée → confirmation explicite du médecin
        $alertes = AllergieService::messages(app(AllergieService::class)->conflits(
            $dossier->patient->allergies, MedicamentStock::whereIn('id', collect($data['lignes'])->pluck('medicament_stock_id'))->get()
        ));
        if ($alertes !== [] && ! $request->boolean('confirmer_allergie')) {
            return back()->withErrors(['allergie' => $alertes])->withInput();
        }

        $ordonnance = DB::transaction(function () use ($dossier, $data, $alertes) {
            $ord = $dossier->ordonnances()->create(['medecin_id' => auth()->id(), 'notes' => $data['notes'] ?? null, 'statut' => 'en_attente']
                + ($alertes ? ['allergie_alertes' => $alertes, 'allergie_confirmee_par' => auth()->id(), 'allergie_confirmee_at' => now()] : []));
            foreach ($data['lignes'] as $l) {
                $ord->lignes()->create($l);
            }

            return $ord;
        });

        $this->journal->log('ordonnance.emise', 'Ordonnance #'.$ordonnance->id.' émise ('.count($data['lignes']).' ligne(s)) et transmise à la pharmacie', $dossier);
        if ($alertes) {
            $this->journal->log('ordonnance.allergie_maintenue', 'Ordonnance #'.$ordonnance->id.' maintenue malgré l\'alerte d\'allergie : '.implode(' ', $alertes), $dossier);
        }
        Notification::send(User::role(Role::Pharmacien)->actifs()->get(), EvenementDossier::pour($dossier, 'Nouvelle ordonnance',
            'Ordonnance #'.$ordonnance->id.' pour '.$dossier->patient->name.' ('.$dossier->code_acces.')'.($alertes ? ' — alerte d\'allergie maintenue par le médecin, à vérifier.' : ''),
            route('pharmacie.ordonnances.show', $ordonnance), $alertes ? 'warning' : 'info'));

        return back()->with('success', 'Ordonnance transmise à la pharmacie.');
    }

    /** Modification d'une ordonnance déjà validée (quantités, posologies, lignes ajoutées ou retirées). */
    public function modifierOrdonnance(Request $request, Dossier $dossier, Ordonnance $ordonnance): RedirectResponse
    {
        $this->verifierMedecin($dossier);
        abort_unless($ordonnance->dossier_id === $dossier->id, 404);
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.id' => ['nullable', 'integer'],
            'lignes.*.medicament_stock_id' => ['required', 'exists:medicament_stocks,id'],
            'lignes.*.quantite' => ['required', 'integer', 'min:1', 'max:1000'],
            'lignes.*.posologie' => ['nullable', 'string', 'max:255'],
            'lignes.*.duree' => ['nullable', 'string', 'max:60'],
        ]);
        // Nouvelle alerte d'allergie (médicament ajouté ou remplacé) : à confirmer comme à la prescription
        $alertes = AllergieService::messages(app(AllergieService::class)->conflits(
            $dossier->patient->allergies, MedicamentStock::whereIn('id', collect($data['lignes'])->pluck('medicament_stock_id'))->get()
        ));
        $nouvelles = array_values(array_diff($alertes, $ordonnance->allergie_alertes ?? []));
        if ($nouvelles !== [] && ! $request->boolean('confirmer_allergie')) {
            return back()->withErrors(['ordonnance_'.$ordonnance->id => $nouvelles, 'allergie_'.$ordonnance->id => 'Confirmation requise.'])
                ->withInput($request->except('confirmer_allergie') + ['_ordonnance' => $ordonnance->id]);
        }
        try {
            app(OrdonnanceService::class)->modifier($ordonnance, array_values($data['lignes']), $data['notes'] ?? null, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['ordonnance_'.$ordonnance->id => $e->getMessage()])->withInput($request->all() + ['_ordonnance' => $ordonnance->id]);
        }
        if ($nouvelles !== []) {
            $ordonnance->update(['allergie_alertes' => $alertes, 'allergie_confirmee_par' => $request->user()->id, 'allergie_confirmee_at' => now()]);
            $this->journal->log('ordonnance.allergie_maintenue', 'Ordonnance #'.$ordonnance->id.' modifiée et maintenue malgré l\'alerte d\'allergie : '.implode(' ', $nouvelles), $dossier);
        }

        return back()->with('success', 'Ordonnance #'.$ordonnance->id.' modifiée. La pharmacie a été prévenue.');
    }

    public function annulerOrdonnance(Request $request, Dossier $dossier, Ordonnance $ordonnance): RedirectResponse
    {
        $this->verifierMedecin($dossier);
        abort_unless($ordonnance->dossier_id === $dossier->id, 404);
        try {
            app(OrdonnanceService::class)->annuler($ordonnance, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['ordonnance_'.$ordonnance->id => $e->getMessage()]);
        }

        return back()->with('success', 'Ordonnance #'.$ordonnance->id.' annulée. La pharmacie a été prévenue.');
    }

    /** Le patient est venu à son rendez-vous : consultation du RDV dans le même dossier. */
    public function honorerRendezVous(Request $request, Dossier $dossier, RendezVous $rdv): RedirectResponse
    {
        $this->verifierMedecin($dossier);
        abort_unless($rdv->dossier_id === $dossier->id, 404);
        try {
            app(RendezVousService::class)->honorer($rdv, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['rendez_vous' => $e->getMessage()]);
        }

        return redirect()->route('medecin.dossiers.show', $dossier)->with('success', 'Consultation du rendez-vous du '.$rdv->date_prevue->format('d/m/Y').' ouverte. Saisissez vos observations datées, puis requalifiez le statut.');
    }

    /** Nouveau rendez-vous après une absence : le secrétariat prévient le patient. */
    public function reprogrammerRendezVous(Request $request, Dossier $dossier, RendezVous $rdv): RedirectResponse
    {
        $this->verifierMedecin($dossier);
        abort_unless($rdv->dossier_id === $dossier->id, 404);
        $data = $request->validate(['date' => ['required', 'date', 'after:now']]);
        try {
            $nouveau = app(RendezVousService::class)->reprogrammer($rdv, $data['date'], $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['rendez_vous' => $e->getMessage()]);
        }

        return back()->with('success', 'Rendez-vous reprogrammé au '.$nouveau->date_prevue->format('d/m/Y à H:i').' ('.$nouveau->reprogrammation.'/'.RendezVous::REPROGRAMMATIONS_MAX.'). Le secrétariat a été notifié pour prévenir le patient.');
    }

    /** Après 3 rendez-vous manqués : clôture du dossier (patient perdu de vue). */
    public function cloreSuivi(Request $request, Dossier $dossier): RedirectResponse
    {
        $this->verifierMedecin($dossier);
        try {
            app(RendezVousService::class)->cloreSuivi($dossier, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['rendez_vous' => $e->getMessage()]);
        }

        return redirect()->route('medecin.dashboard')->with('success', 'Dossier de '.$dossier->patient->name.' clos : patient perdu de vue.');
    }

    /** Demande d'examen : transmise automatiquement au laboratoire / imagerie. */
    public function examen(Request $request, Dossier $dossier): RedirectResponse
    {
        $this->verifierMedecin($dossier);
        $data = $request->validate([
            'type' => ['required', 'in:laboratoire,radiologie'],
            'libelle' => ['required', 'string', 'max:255'],
            'details' => ['nullable', 'string', 'max:2000'],
            'priorite' => ['required', 'in:normale,urgente'],
        ]);
        // Prix du catalogue géré par le Directeur (0 pour un examen saisi hors catalogue)
        $prix = ExamenCatalogue::prixDe($data['type'], $data['libelle']);
        $demande = $dossier->examens()->create($data + ['medecin_id' => auth()->id(), 'prix' => $prix]);

        $this->journal->log('examen.demande', 'Demande d\'examen : '.$data['libelle'].' ('.$demande->typeLabel().($data['priorite'] === 'urgente' ? ', urgente' : '').')', $dossier);
        Notification::send(User::role(Role::Laborantin)->actifs()->get(), EvenementDossier::pour($dossier, 'Nouvelle demande d\'examen', $data['libelle'].' — '.$dossier->patient->name.' ('.$dossier->code_acces.')', route('labo.demandes.show', $demande), $data['priorite'] === 'urgente' ? 'danger' : 'info'));

        return back()->with('success', 'Demande transmise au plateau technique.');
    }

    /** Étape 6 bis : qualification obligatoire du statut patient + compte-rendu de sortie. */
    public function statut(Request $request, Dossier $dossier): RedirectResponse
    {
        $this->verifierMedecin($dossier);
        $data = $request->validate([
            'statut' => ['required', 'in:en_cours,gueri_suivi,gueri_libere,decede'],
            'compte_rendu' => ['nullable', 'string', 'max:10000'],
            'consignes_sortie' => ['nullable', 'string', 'max:5000'],
            'prochain_rdv' => $request->input('statut') === 'gueri_suivi' ? ['nullable', 'date', 'after:now'] : ['nullable', 'date'],
        ]);
        $statut = StatutDossier::from($data['statut']);

        if ($statut !== StatutDossier::EnCours && blank($data['compte_rendu'] ?? null)) {
            return back()->withErrors(['compte_rendu' => 'Le compte-rendu est obligatoire pour clôturer les soins.'])->withInput();
        }
        if ($statut === StatutDossier::GueriSuivi && blank($data['prochain_rdv'] ?? null)) {
            return back()->withErrors(['prochain_rdv' => 'Un prochain rendez-vous est requis pour un patient guéri en suivi.'])->withInput();
        }

        $dossier->update([
            'statut' => $statut,
            'statut_medical_at' => now(),
            'compte_rendu' => $data['compte_rendu'] ?? $dossier->compte_rendu,
            'consignes_sortie' => $data['consignes_sortie'] ?? $dossier->consignes_sortie,
            'prochain_rdv' => $statut === StatutDossier::GueriSuivi ? $data['prochain_rdv'] : null,
        ]);

        $this->journal->log('statut.'.$statut->value, 'Statut qualifié : '.$statut->label(), $dossier);

        if ($statut !== StatutDossier::EnCours) {
            Notification::send(User::role(Role::Secretaire)->actifs()->get(), EvenementDossier::pour($dossier, 'Dossier à remettre', $dossier->patient->name.' — '.$statut->label().'. Dossier prêt pour la sortie.', route('secretariat.dossiers.show', $dossier), 'success'));
            app(FacturationService::class)->signalerCaisse($dossier, 'Dossier à facturer', $dossier->patient->name.' ('.$dossier->code_acces.') — soins terminés ('.$statut->label().')', 'info');
            if ($statut !== StatutDossier::Decede) {
                $dossier->patient->notify(EvenementDossier::pour($dossier, 'Fin des soins', 'Statut : '.$statut->label().'. Passez au secrétariat pour récupérer votre dossier.', route('patient.dashboard'), 'success'));
            }
        }

        return back()->with('success', 'Statut « '.$statut->label().' » enregistré.');
    }

    /** Relève / transfert de main à un confrère avec résumé d'activité automatique. */
    public function transferer(Request $request, Dossier $dossier): RedirectResponse
    {
        $this->verifierMedecin($dossier);
        $data = $request->validate(['medecin_id' => ['required', 'exists:users,id'], 'motif' => ['nullable', 'string', 'max:500']]);
        $cible = User::findOrFail($data['medecin_id']);
        if (! $cible->hasRole(Role::Medecin)) {
            return back()->withErrors(['medecin_id' => 'Le destinataire doit être un médecin.']);
        }

        $resume = sprintf(
            'Résumé : %d symptôme(s), %d constante(s), %d ordonnance(s), %d examen(s). Diagnostic : %s',
            $dossier->symptomes()->count(), $dossier->constantes()->count(), $dossier->ordonnances()->count(), $dossier->examens()->count(),
            $dossier->diagnostic ?: 'non renseigné'
        );
        $ancien = auth()->user();
        $dossier->update(['medecin_id' => $cible->id, 'bloc_id' => $cible->bloc_id ?? $dossier->bloc_id]);
        $this->journal->log('dossier.transfert', 'Relève : Dr '.$ancien->name.' → Dr '.$cible->name.($data['motif'] ? ' — '.$data['motif'] : '').'. '.$resume, $dossier, $ancien);
        $cible->notify(EvenementDossier::pour($dossier, 'Patient transféré', 'Le Dr '.$ancien->name.' vous confie '.$dossier->patient->name.'. '.$resume, route('medecin.dossiers.show', $dossier), 'warning'));

        return redirect()->route('medecin.dashboard')->with('success', 'Dossier transféré au Dr '.$cible->name.'.');
    }

    /** Hospitalisation : affectation d'un lit du bloc. */
    public function affecterLit(Request $request, Dossier $dossier): RedirectResponse
    {
        $this->verifierMedecin($dossier);
        $data = $request->validate(['lit_id' => ['required', 'exists:lits,id']]);
        $lit = Lit::findOrFail($data['lit_id']);
        if ($lit->statut !== 'libre') {
            return back()->withErrors(['lit_id' => 'Ce lit n\'est pas disponible.']);
        }
        // Libère l'éventuel lit précédent (séjour clôturé) et ouvre un nouveau séjour facturable à la nuitée
        app(HospitalisationService::class)->installer($dossier, $lit);
        $categorie = $lit->categorieAppliquee();
        $this->journal->log('dossier.hospitalisation', 'Hospitalisation — lit '.$lit->numero.($lit->chambre ? ' (chambre '.$lit->chambre.')' : '').($categorie ? ' · '.$categorie->nom : '').' · '.number_format($lit->tarifNuitee(), 0, ',', ' ').' '.config('gesthos.devise').' / nuitée', $dossier);

        return back()->with('success', 'Lit '.$lit->numero.' affecté.');
    }

    /**
     * Allergies déclarées du patient comparées aux médicaments de ses ordonnances (molécule, famille, allergie croisée).
     *
     * @return list<string>
     */
    protected function alertesSecurite(Dossier $dossier): array
    {
        if (blank($dossier->patient->allergies)) {
            return [];
        }
        $service = app(AllergieService::class);
        $alertes = [];
        foreach ($dossier->ordonnances->where('statut', '!=', 'annulee') as $ord) {
            foreach ($service->conflits($dossier->patient->allergies, $ord->lignes->pluck('medicament')->filter()) as $a) {
                $alertes[] = $a['message'].' (ordonnance #'.$ord->id.($ord->allergie_confirmee_at ? ', maintenue par le médecin' : '').')';
            }
        }

        return array_values(array_unique($alertes));
    }

    protected function verifierMedecin(Dossier $dossier, bool $souple = false): void
    {
        $user = auth()->user();
        if ($user->isSuperAdmin()) {
            return;
        }
        if ($dossier->statut === StatutDossier::Clos) {
            abort(403, 'Ce dossier est clos.');
        }
        if (! $souple && $dossier->medecin_id !== $user->id) {
            abort(403, 'Seul le médecin traitant peut modifier ce dossier. Demandez un transfert.');
        }
    }
}
