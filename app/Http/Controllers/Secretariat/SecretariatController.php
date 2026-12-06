<?php

namespace App\Http\Controllers\Secretariat;

use App\Enums\Gravite;
use App\Enums\Role;
use App\Enums\StatutDossier;
use App\Http\Controllers\Controller;
use App\Models\Bloc;
use App\Models\Dossier;
use App\Models\Lit;
use App\Models\User;
use App\Notifications\EvenementDossier;
use App\Services\AccesDossierSecretariat;
use App\Services\CodeGenerator;
use App\Services\HospitalisationService;
use App\Services\JournalService;
use App\Services\TriageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SecretariatController extends Controller
{
    /** Durée (secondes) pendant laquelle le ticket d'accès d'une admission directe reste imprimable. */
    protected const TICKET_SECONDES = 1800;

    public function __construct(
        protected TriageService $triage,
        protected JournalService $journal,
        protected CodeGenerator $codes,
        protected AccesDossierSecretariat $acces,
        protected HospitalisationService $hospitalisation,
    ) {}

    /** Tableau de bord : admissions du jour, patients à orienter, dossiers à remettre, synoptique des blocs. */
    public function dashboard(): View
    {
        $blocs = Bloc::where('actif', true)->orderBy('nom')->get();

        $aOrienter = Dossier::with('patient', 'blocSuggere')->statut(StatutDossier::Admis)->priorise()->get();
        $preEnregistres = Dossier::with('patient')->statut(StatutDossier::PreEnregistre)->latest()->limit(8)->get();
        // Soins terminés et dossier de sortie pas encore remis (un « guéri en suivi » remis n'y figure plus)
        $aRemettre = Dossier::with('patient', 'bloc', 'medecin')->aRemettre()->orderBy('statut_medical_at')->get();

        $stats = [
            'admis_jour' => Dossier::whereDate('admitted_at', today())->count(),
            'en_cours' => Dossier::statut(StatutDossier::EnCours)->count(),
            'en_attente_bloc' => Dossier::statut(StatutDossier::Oriente)->count(),
            'clos_jour' => Dossier::whereDate('closed_at', today())->count(),
        ];

        return view('secretariat.dashboard', compact('blocs', 'aOrienter', 'preEnregistres', 'aRemettre', 'stats'));
    }

    public function admission(): View
    {
        return view('secretariat.admission');
    }

    /**
     * Recherche d'un dossier par code d'accès (scan QR / saisie) ou par patient.
     * Le code d'accès complet ouvre le dossier ; une recherche par nom ou téléphone mène à l'écran
     * de déverrouillage (code ou PIN du patient exigé).
     */
    public function rechercher(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:60']]);
        $code = Str::upper(trim($data['code']));

        $dossier = Dossier::where('code_acces', $code)->latest()->first();
        if (! $dossier && ! str_starts_with($code, 'PAT-')) {
            $dossier = Dossier::where('code_acces', 'PAT-'.$code)->latest()->first();
        }
        if ($dossier) {
            $this->acces->deverrouiller($dossier);
            $this->journal->log('dossier.acces', 'Dossier ouvert au secrétariat (code d\'accès saisi)', $dossier);

            return redirect()->route('secretariat.dossiers.show', $dossier);
        }

        // Recherche par nom / téléphone du patient sur un dossier actif : accès soumis au code ou au PIN
        $dossier = Dossier::actifs()->whereHas('patient', function ($q) use ($data) {
            $q->where('name', 'like', '%'.$data['code'].'%')->orWhere('telephone', 'like', '%'.$data['code'].'%');
        })->latest()->first();

        if (! $dossier) {
            return back()->withErrors(['code' => 'Aucun dossier trouvé pour « '.$data['code'].' ». Vérifiez le code ou créez une admission directe.'])->withInput();
        }

        return redirect()->route('secretariat.dossiers.show', $dossier)
            ->with('info', 'Dossier trouvé pour « '.$data['code'].' » : saisissez le code d\'accès ou le PIN du patient pour l\'ouvrir.');
    }

    /** Déverrouillage d'un dossier par saisie du code d'accès ou du PIN du patient. */
    public function deverrouiller(Request $request, Dossier $dossier): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.required' => 'Saisissez le code d\'accès ou le PIN du patient.']);

        $this->verifierLimiteTentatives($request, $dossier, 'code');
        $preuve = $this->acces->verifier($dossier, $data['code']);
        if (! $preuve) {
            $this->tentativeEchouee($request, $dossier);

            return back()->withErrors(['code' => 'Code d\'accès ou PIN incorrect.']);
        }

        RateLimiter::clear($this->cleTentatives($request, $dossier));
        $this->acces->deverrouiller($dossier);
        $this->journal->log('dossier.acces', 'Dossier ouvert au secrétariat ('.($preuve === 'pin' ? 'PIN' : 'code d\'accès').' vérifié)', $dossier);

        return redirect()->route('secretariat.dossiers.show', $dossier);
    }

    public function createDirecte(): View
    {
        // Mutuelles enregistrées par le Directeur d'abord (taux par catégorie appliqués à la caisse), puis organismes déjà saisis
        $assurances = \App\Models\Mutuelle::actives()->pluck('nom')->merge(User::role(Role::Patient)->whereNotNull('assurance_nom')->where('assurance_nom', '!=', '')
            ->distinct()->orderBy('assurance_nom')->limit(50)->pluck('assurance_nom'))->unique(fn ($n) => mb_strtolower(trim($n)))->values();

        return view('secretariat.admission-directe', compact('assurances'));
    }

    /** Admission directe / sans code : création (ou rattachement) du patient et ouverture immédiate du dossier. */
    public function storeDirecte(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'date_naissance' => ['nullable', 'date', 'before:today'],
            'sexe' => ['nullable', 'in:M,F'],
            'accompagnant' => ['nullable', 'string', 'max:255'],
            'motif' => ['required', 'string', 'min:5', 'max:3000'],
            'gravite' => ['required', 'in:faible,moyenne,elevee,critique'],
            'mode_admission' => ['required', 'in:direct,urgence'],
            'assurance_nom' => ['nullable', 'string', 'max:255'],
            'numero_assurance' => ['nullable', 'string', 'max:60'],
            'taux_couverture' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);
        $data['name'] = trim(preg_replace('/\s+/', ' ', $data['name']));

        // Le compte patient est identifié AVANT la transaction : un e-mail déjà utilisé par une autre
        // personne ne doit jamais rattacher le dossier à cette personne (le nom saisi doit être respecté).
        [$patient, $rattache] = $this->identifierPatient($data);

        $dossier = DB::transaction(function () use ($data, $request, $patient) {
            if (! $patient) {
                $email = filled($data['email'] ?? null) ? Str::lower($data['email']) : null;
                $patient = User::create([
                    'name' => $data['name'],
                    'email' => $email ?? 'patient.'.Str::lower(Str::random(10)).'@gesthos.local',
                    'password' => Str::random(24),
                    'role' => Role::Patient->value,
                    'telephone' => $data['telephone'] ?? null,
                    'date_naissance' => $data['date_naissance'] ?? null,
                    'sexe' => $data['sexe'] ?? null,
                ]);
            } else {
                // Compléter le profil existant sans écraser ce qui est déjà renseigné
                $complement = array_filter([
                    'telephone' => blank($patient->telephone) ? ($data['telephone'] ?? null) : null,
                    'date_naissance' => blank($patient->date_naissance) ? ($data['date_naissance'] ?? null) : null,
                    'sexe' => blank($patient->sexe) ? ($data['sexe'] ?? null) : null,
                ]);
                if ($complement) {
                    $patient->update($complement);
                }
            }

            if (filled($data['assurance_nom'] ?? null)) {
                $patient->update([
                    'assurance_nom' => trim($data['assurance_nom']),
                    'numero_assurance' => $data['numero_assurance'] ?? $patient->numero_assurance,
                    'taux_couverture' => (int) ($data['taux_couverture'] ?? $patient->taux_couverture ?? 0),
                ]);
            }

            $gravite = Gravite::from($data['gravite']);
            $dossier = Dossier::create([
                'patient_id' => $patient->id,
                'code_acces' => $this->codes->codeAccesPatient(),
                'pin' => $this->codes->pin(),
                'statut' => StatutDossier::Admis,
                'mode_admission' => $data['mode_admission'],
                'motif_admission' => $data['motif'],
                'accompagnant' => $data['accompagnant'] ?? null,
                // La gravité choisie à l'accueil est la gravité retenue (l'IA ne fait que la conseiller)
                'gravite_declaree' => $gravite,
                'gravite_retenue' => $gravite,
                'secretaire_id' => $request->user()->id,
                'admitted_at' => now(),
            ]);
            $dossier->symptomes()->create([
                'description' => $data['motif'],
                'gravite' => $data['gravite'],
                'source' => 'secretariat',
            ]);
            $dossier->load('symptomes', 'patient');
            $this->triage->appliquer($dossier);
            $dossier->save();

            $this->journal->log('dossier.admission_directe', 'Admission directe'.($data['mode_admission'] === 'urgence' ? ' (protocole urgence)' : '').' au secrétariat — gravité retenue : '.$gravite->label(), $dossier);

            return $dossier;
        });

        // L'agent qui crée le dossier y a accès ; le ticket (code + PIN) est imprimable pendant 30 minutes.
        $this->acces->deverrouiller($dossier);
        $cleTickets = 'secretariat.tickets.'.$request->user()->id;
        session([$cleTickets => array_filter(
            session($cleTickets, []) + [$dossier->id => now()->timestamp],
            fn ($ts) => now()->timestamp - $ts <= self::TICKET_SECONDES
        )]);

        return redirect()->route('secretariat.dossiers.show', $dossier)->with([
            'success' => 'Dossier ouvert pour '.$dossier->patient->name.($rattache ? ' (compte patient existant rattaché).' : '.').' Vérifiez l\'orientation suggérée.',
            'ticket_acces' => ['dossier_id' => $dossier->id, 'code' => $dossier->code_acces, 'pin' => $dossier->pin, 'patient' => $dossier->patient->name],
        ]);
    }

    /** Ticket d'accès (code + QR + PIN) à remettre au patient admis directement. */
    public function ticket(Dossier $dossier): View
    {
        $emis = session('secretariat.tickets.'.auth()->id(), [])[$dossier->id] ?? null;
        abort_unless($emis && now()->timestamp - $emis <= self::TICKET_SECONDES && $this->acces->estDeverrouille($dossier), 403,
            'Le ticket d\'accès n\'est imprimable qu\'au moment de l\'admission.');
        $dossier->load('patient');

        return view('secretariat.ticket', compact('dossier'));
    }

    /** Vue synoptique temps réel des blocs : capacité, occupation, médecins actifs, lits. */
    public function blocs(): View
    {
        $blocs = Bloc::where('actif', true)->with(['lits.dossier.patient', 'medecins'])->orderBy('nom')->get();

        return view('secretariat.blocs', compact('blocs'));
    }

    public function updateLit(Request $request, Lit $lit): RedirectResponse
    {
        $data = $request->validate(['statut' => ['required', 'in:libre,desinfection,maintenance']]);
        if ($lit->statut === 'occupe') {
            return back()->withErrors(['statut' => 'Ce lit est occupé : il sera libéré à la sortie du patient.']);
        }
        $lit->update(['statut' => $data['statut'], 'dossier_id' => null, 'occupe_depuis' => null]);

        return back()->with('success', 'Lit '.$lit->numero.' : '.$lit->statutLabel().'.');
    }

    public function dossiers(Request $request): View
    {
        $q = Dossier::with('patient', 'bloc', 'medecin')->latest();
        if ($request->filled('statut')) {
            $q->where('statut', $request->statut);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $q->where(fn ($qq) => $qq->where('code_acces', 'like', "%$s%")->orWhereHas('patient', fn ($p) => $p->where('name', 'like', "%$s%")));
        }
        $dossiers = $q->paginate(20)->withQueryString();

        return view('secretariat.dossiers', compact('dossiers'));
    }

    public function show(Dossier $dossier): View
    {
        // Sans code d'accès ni PIN, le secrétariat ne voit que l'écran de déverrouillage
        if (! $this->acces->estDeverrouille($dossier)) {
            $dossier->load('patient');

            return view('secretariat.verrou', ['dossier' => $dossier, 'duree' => $this->acces->dureeMinutes()]);
        }

        $dossier->load('patient', 'symptomes', 'bloc', 'blocSuggere', 'medecin', 'remisPar', 'ordonnances.lignes.medicament', 'examens', 'facture', 'journal.user', 'constantes.auteur');

        // Recalcul du triage en direct pour refléter la disponibilité actuelle des blocs
        $analyse = $this->triage->analyser($dossier);
        $blocs = Bloc::where('actif', true)->orderBy('nom')->get();

        return view('dossiers.show', ['dossier' => $dossier, 'mode' => 'secretariat', 'analyse' => $analyse, 'blocs' => $blocs]);
    }

    /** Étape 3 : saisie du code → ouverture du dossier (statut admis). */
    public function admettre(Request $request, Dossier $dossier): RedirectResponse
    {
        if ($dossier->statut !== StatutDossier::PreEnregistre) {
            return back()->with('warning', 'Ce dossier est déjà admis.');
        }
        $data = $request->validate(['pin' => ['nullable', 'digits:4'], 'accompagnant' => ['nullable', 'string', 'max:255']]);

        if (! empty($data['pin'])) {
            $this->verifierLimiteTentatives($request, $dossier, 'pin');
            if (! hash_equals((string) $dossier->pin, $data['pin'])) {
                $this->tentativeEchouee($request, $dossier);

                return back()->withErrors(['pin' => 'Code PIN incorrect.']);
            }
            $this->acces->deverrouiller($dossier);
        } elseif (! $this->acces->estDeverrouille($dossier)) {
            return back()->withErrors(['pin' => 'Saisissez le PIN ou le code d\'accès du patient pour ouvrir son dossier.']);
        }

        $dossier->update([
            'statut' => StatutDossier::Admis,
            'admitted_at' => now(),
            'secretaire_id' => $request->user()->id,
            'accompagnant' => $data['accompagnant'] ?? $dossier->accompagnant,
        ]);
        $dossier->load('symptomes', 'patient');
        $this->triage->appliquer($dossier);
        $dossier->save();

        $this->journal->log('dossier.admis', 'Patient accueilli au secrétariat (code '.$dossier->code_acces.')', $dossier);
        $dossier->patient->notify(EvenementDossier::pour($dossier, 'Arrivée enregistrée', 'Votre dossier a été ouvert au secrétariat. Vous allez être orienté vers un bloc.', route('patient.dashboard'), 'success'));

        return back()->with('success', 'Dossier ouvert. Validez ou ajustez l\'orientation proposée.');
    }

    /** Étape 4-5 : validation de l'orientation, notification du bloc. */
    public function orienter(Request $request, Dossier $dossier): RedirectResponse
    {
        if ($refus = $this->exigerAcces($dossier)) {
            return $refus;
        }
        if (! in_array($dossier->statut, [StatutDossier::Admis, StatutDossier::Oriente], true)) {
            return back()->withErrors(['bloc_id' => 'Ce dossier ne peut plus être orienté (statut : '.$dossier->statut->label().').']);
        }
        $data = $request->validate([
            'bloc_id' => ['required', 'exists:blocs,id'],
            'gravite' => ['nullable', 'in:faible,moyenne,elevee,critique'],
        ]);
        $bloc = Bloc::findOrFail($data['bloc_id']);
        $suggere = $dossier->bloc_suggere_id === $bloc->id;
        $gravite = ! empty($data['gravite']) ? Gravite::from($data['gravite']) : $dossier->gravite();

        $dossier->update([
            'bloc_id' => $bloc->id,
            'statut' => StatutDossier::Oriente,
            'oriented_at' => now(),
            // La gravité validée par le secrétariat est la gravité retenue ; l'estimation IA reste inchangée
            'gravite_retenue' => $gravite,
            'secretaire_id' => $dossier->secretaire_id ?? $request->user()->id,
        ]);

        $this->journal->log('dossier.oriente', 'Orientation vers '.$bloc->nom.($suggere ? ' (suggestion IA validée)' : ' (ajustement manuel)').($gravite ? ' — gravité retenue : '.$gravite->label() : ''), $dossier, null, ['suggestion_ia' => $dossier->blocSuggere?->nom, 'gravite_ia' => $dossier->gravite_ia?->value]);

        // Notification push in-app aux médecins du bloc
        $medecins = $bloc->medecins()->get();
        Notification::send($medecins, EvenementDossier::pour(
            $dossier,
            'Nouveau patient orienté — '.$bloc->nom,
            $dossier->patient->name.' ('.($dossier->gravite()?->label() ?? 'gravité non évaluée').') attend une prise en charge.',
            route('medecin.dossiers.show', $dossier),
            $dossier->gravite()?->weight() >= 3 ? 'danger' : 'info'
        ));
        $dossier->patient->notify(EvenementDossier::pour($dossier, 'Orientation confirmée', 'Vous êtes orienté vers le bloc '.$bloc->nom.'. Un médecin va vous prendre en charge.', route('patient.dashboard')));

        return redirect()->route('secretariat.dashboard')->with('success', $dossier->patient->name.' orienté vers '.$bloc->nom.'. Le bloc a été notifié ('.$medecins->count().' médecin(s)).');
    }

    /** Étape 7/9 : remise du dossier au patient et clôture administrative (ou maintien actif si guéri en suivi). */
    public function remettre(Request $request, Dossier $dossier): RedirectResponse
    {
        if ($refus = $this->exigerAcces($dossier)) {
            return $refus;
        }
        if (! $dossier->peutEtreRemis()) {
            return back()->withErrors(['statut' => 'Le médecin n\'a pas encore qualifié le statut de sortie du patient.']);
        }
        if ($dossier->estRemis()) {
            return back()->with('info', 'Ce dossier a déjà été remis au patient le '.$dossier->remis_at->format('d/m/Y à H:i').'.');
        }
        // Remise refusée tant que tout n'est pas facturé et soldé
        $situation = app(\App\Services\FacturationService::class)->situationDossier($dossier);
        if ($situation['bloque']) {
            $motifs = [];
            if ($situation['impayees']->isNotEmpty()) {
                $motifs[] = $situation['impayees']->count().' facture(s) non soldée(s) — reste à payer '.\App\Services\FacturationService::montant($situation['reste']);
            }
            if ($situation['non_factures'] !== []) {
                $motifs[] = 'des actes ne sont pas encore facturés par la caisse';
            }
            $this->journal->log('dossier.remise_refusee', 'Remise du dossier de sortie refusée : '.implode(' ; ', $motifs), $dossier);

            return back()->withErrors(['facturation' => 'Remise impossible : '.implode(' ; ', $motifs).'. Le patient doit d\'abord passer à la caisse.']);
        }

        // Séjour en cours déjà facturé en partie : les nuitées jusqu'à la sortie restent à encaisser
        $sejourFacture = \App\Models\Hospitalisation::where('dossier_id', $dossier->id)->whereNull('fin_at')->exists()
            && $dossier->factures()->where('statut', '!=', 'annulee')->exists();

        DB::transaction(function () use ($dossier, $request) {
            // Libération du lit éventuel : le séjour est clôturé et reste facturable
            $this->hospitalisation->liberer($dossier);
            $remise = ['remis_at' => now(), 'remis_par' => $request->user()->id];

            if ($dossier->statut === StatutDossier::GueriSuivi) {
                // Le dossier reste actif et suivi : la remise est notée (il quitte « Dossiers à remettre »)
                $dossier->update(['closed_at' => null] + $remise);
                $this->journal->log('dossier.remis', 'Dossier remis au patient — reste actif (guéri en suivi, prochain RDV '.($dossier->prochain_rdv?->format('d/m/Y H:i') ?? 'à fixer').')', $dossier);
            } else {
                $dossier->update(['statut' => StatutDossier::Clos, 'closed_at' => now()] + $remise);
                $this->journal->log('dossier.clos', 'Dossier remis au patient et clos', $dossier);
            }
        });

        if ($sejourFacture && app(\App\Services\FacturationService::class)->resteAFacturer($dossier) !== []) {
            app(\App\Services\FacturationService::class)->signalerCaisse($dossier, 'Nuitées à facturer', $dossier->patient->name.' ('.$dossier->code_acces.') — sortie d\'hospitalisation, nuitées à régler');
        }
        $dossier->patient->notify(EvenementDossier::pour($dossier, 'Dossier de sortie disponible', 'Votre compte-rendu, ordonnance et prochain rendez-vous sont consultables dans votre espace.', route('patient.dossiers.show', $dossier), 'success'));

        return redirect()->route('secretariat.dashboard')->with('success', 'Dossier remis à '.$dossier->patient->name.'.');
    }

    /** Fiche imprimable remise au patient. */
    public function imprimer(Dossier $dossier): View|RedirectResponse
    {
        if ($refus = $this->exigerAcces($dossier)) {
            return $refus;
        }
        $dossier->load('patient', 'symptomes', 'bloc', 'medecin', 'ordonnances.lignes.medicament', 'examens', 'observationsMedicales.medecin');
        $situation = app(\App\Services\FacturationService::class)->situationDossier($dossier);

        return view('dossiers.imprimer', compact('dossier', 'situation'));
    }

    /** Rendez-vous : nouveaux RDV à communiquer aux patients (après une absence) et RDV des prochains jours. */
    public function rendezVous(): View
    {
        $aPrevenir = \App\Models\RendezVous::with('dossier.patient', 'medecin')->where('statut', 'prevu')
            ->where('reprogrammation', '>', 0)->whereNull('communique_at')->orderBy('date_prevue')->get();
        $prochains = \App\Models\RendezVous::with('dossier.patient', 'medecin', 'communiquePar')->where('statut', 'prevu')
            ->whereBetween('date_prevue', [today(), today()->addDays(7)->endOfDay()])->orderBy('date_prevue')->get();
        $absents = \App\Models\RendezVous::with('dossier.patient', 'medecin')->whereIn('statut', ['manque', 'reprogramme'])
            ->where('date_prevue', '>=', today()->subDays(30))->orderByDesc('date_prevue')->limit(20)->get();

        return view('secretariat.rendez-vous', compact('aPrevenir', 'prochains', 'absents'));
    }

    /** Le patient a été prévenu de son nouveau rendez-vous (téléphone) ou est notifié via l'appli. */
    public function communiquerRendezVous(Request $request, \App\Models\RendezVous $rdv): RedirectResponse
    {
        $data = $request->validate(['mode' => ['required', 'in:telephone,appli']]);
        try {
            app(\App\Services\RendezVousService::class)->communiquer($rdv, $data['mode'], $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['rendez_vous' => $e->getMessage()]);
        }

        return back()->with('success', $data['mode'] === 'appli'
            ? $rdv->dossier->patient->name.' a été notifié de son nouveau rendez-vous dans l\'appli.'
            : 'Appel noté : '.$rdv->dossier->patient->name.' est prévenu de son nouveau rendez-vous.');
    }

    // ------------------------------------------------------------------ Outils internes

    /**
     * Identifie le compte patient à rattacher à une admission directe.
     *
     * - Un e-mail appartenant à un membre du personnel est refusé.
     * - Un e-mail appartenant à un autre patient (nom différent) est refusé : c'était la cause du « nom
     *   par défaut » (ex. un e-mail mémorisé par le navigateur rattachait chaque admission au même patient).
     * - Sans e-mail, un patient existant n'est repris que si le téléphone ET le nom correspondent.
     *
     * @return array{0: ?User, 1: bool} [patient existant ou null, rattachement effectué]
     */
    protected function identifierPatient(array $data): array
    {
        if (filled($data['email'] ?? null)) {
            $existant = User::where('email', Str::lower(trim($data['email'])))->first();
            if ($existant) {
                if (! $existant->isPatient()) {
                    throw ValidationException::withMessages(['email' => 'Cet e-mail appartient à un compte du personnel. Saisissez l\'e-mail personnel du patient ou laissez le champ vide.']);
                }
                if (! $this->memePersonne($existant->name, $data['name'])) {
                    throw ValidationException::withMessages(['email' => 'Cet e-mail est déjà celui du patient « '.$existant->name.' ». Videz le champ e-mail pour créer le dossier de « '.$data['name'].' », ou saisissez le nom exact du titulaire pour rattacher le dossier à son compte.']);
                }

                return [$existant, true];
            }
        }

        if (filled($data['telephone'] ?? null)) {
            $candidat = User::role(Role::Patient)->where('telephone', trim($data['telephone']))->get()
                ->first(fn (User $u) => $this->memePersonne($u->name, $data['name']));
            if ($candidat) {
                return [$candidat, true];
            }
        }

        return [null, false];
    }

    /** Compare deux noms sans tenir compte de la casse, des accents, des espaces ni de l'ordre des mots. */
    protected function memePersonne(string $a, string $b): bool
    {
        $normaliser = fn (string $s) => collect(preg_split('/[\s\-]+/', Str::lower(Str::ascii(trim($s)))))
            ->filter()->sort()->values()->implode(' ');

        return $normaliser($a) !== '' && $normaliser($a) === $normaliser($b);
    }

    /** Renvoie vers l'écran de déverrouillage si le dossier n'a pas été ouvert avec le code ou le PIN. */
    protected function exigerAcces(Dossier $dossier): ?RedirectResponse
    {
        if ($this->acces->estDeverrouille($dossier)) {
            return null;
        }

        return redirect()->route('secretariat.dossiers.show', $dossier)
            ->withErrors(['code' => 'Saisissez le code d\'accès ou le PIN du patient pour accéder à ce dossier.']);
    }

    protected function cleTentatives(Request $request, Dossier $dossier): string
    {
        return 'secretariat-acces|'.$request->user()->id.'|'.$dossier->id;
    }

    /** Anti force brute : 5 erreurs par dossier et 20 erreurs au total par agent sur 10 minutes. */
    protected function verifierLimiteTentatives(Request $request, Dossier $dossier, string $champ): void
    {
        $cle = $this->cleTentatives($request, $dossier);
        $cleAgent = 'secretariat-acces|'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($cle, 5) || RateLimiter::tooManyAttempts($cleAgent, 20)) {
            $minutes = (int) ceil(max(RateLimiter::availableIn($cle), RateLimiter::availableIn($cleAgent)) / 60);
            throw ValidationException::withMessages([$champ => 'Trop de saisies erronées. Réessayez dans '.max(1, $minutes).' minute(s).']);
        }
    }

    protected function tentativeEchouee(Request $request, Dossier $dossier): void
    {
        $cle = $this->cleTentatives($request, $dossier);
        RateLimiter::hit($cle, 600);
        RateLimiter::hit('secretariat-acces|'.$request->user()->id, 600);
        if (RateLimiter::attempts($cle) === 5) {
            $this->journal->log('dossier.acces_bloque', 'Accès au dossier bloqué 10 minutes après 5 saisies erronées du code / PIN', $dossier);
        }
    }
}
