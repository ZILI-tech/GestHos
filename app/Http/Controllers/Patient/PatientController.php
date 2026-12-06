<?php

namespace App\Http\Controllers\Patient;

use App\Enums\Gravite;
use App\Enums\Role;
use App\Enums\StatutDossier;
use App\Http\Controllers\Controller;
use App\Models\Dossier;
use App\Models\User;
use App\Notifications\EvenementDossier;
use App\Services\CodeGenerator;
use App\Services\JournalService;
use App\Services\TriageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

class PatientController extends Controller
{
    public function __construct(
        protected CodeGenerator $codes,
        protected TriageService $triage,
        protected JournalService $journal,
    ) {}

    /** Page d'atterrissage du patient : dossier actif, code d'accès, suivi, historique. */
    public function dashboard(): View
    {
        $user = auth()->user();
        $dossier = $user->dossierActif();
        $dossier?->load('symptomes', 'bloc', 'medecin', 'ordonnances.lignes.medicament', 'examens', 'facture');

        $historique = $user->dossiers()->with('bloc', 'medecin')
            ->when($dossier, fn ($q) => $q->where('id', '!=', $dossier->id))
            ->latest()->limit(5)->get();

        $notifications = $user->unreadNotifications()->limit(5)->get();

        return view('patient.dashboard', compact('user', 'dossier', 'historique', 'notifications'));
    }

    public function editProfil(): View
    {
        return view('patient.profil', ['user' => auth()->user()]);
    }

    public function updateProfil(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'telephone' => ['required', 'string', 'max:30'],
            'date_naissance' => ['required', 'date', 'before:today'],
            'sexe' => ['required', 'in:M,F'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'piece_identite' => ['nullable', 'string', 'max:60'],
            'groupe_sanguin' => ['nullable', 'string', 'max:5'],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'antecedents' => ['nullable', 'string', 'max:2000'],
            'assurance_nom' => ['nullable', 'string', 'max:255'],
            'numero_assurance' => ['nullable', 'string', 'max:60'],
            'taux_couverture' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);
        $data['taux_couverture'] = $data['assurance_nom'] ? ($data['taux_couverture'] ?? 0) : 0;

        $request->user()->update($data);

        return redirect()->route('patient.dashboard')->with('success', 'Votre profil a été mis à jour.');
    }

    /** Formulaire de déclaration des symptômes (clavier ou dictée vocale). */
    public function createSymptomes(): View
    {
        $user = auth()->user();
        $dossier = $user->dossierActif();

        return view('patient.symptomes', compact('user', 'dossier'));
    }

    /**
     * Enregistre les symptômes : crée le dossier (code + PIN) s'il n'y en a pas d'actif,
     * sinon ajoute le symptôme au dossier en cours. Le triage IA est pré-calculé.
     */
    public function storeSymptomes(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'min:10', 'max:3000'],
            'date_apparition' => ['nullable', 'date', 'before_or_equal:today'],
            'gravite' => ['required', 'in:faible,moyenne,elevee,critique'],
            'source' => ['nullable', 'in:clavier,dictee'],
            // Complément de profil optionnel depuis le même écran
            'telephone' => ['nullable', 'string', 'max:30'],
            'date_naissance' => ['nullable', 'date', 'before:today'],
            'sexe' => ['nullable', 'in:M,F'],
        ]);

        $user = $request->user();

        $profil = array_filter([
            'telephone' => $data['telephone'] ?? null,
            'date_naissance' => $data['date_naissance'] ?? null,
            'sexe' => $data['sexe'] ?? null,
        ]);
        if ($profil) {
            $user->update($profil);
        }

        $dossier = DB::transaction(function () use ($user, $data) {
            $dossier = $user->dossierActif();
            $nouveau = false;

            if (! $dossier || ! in_array($dossier->statut, [StatutDossier::PreEnregistre, StatutDossier::Admis], true)) {
                // Un dossier déjà orienté / en cours ne peut plus être modifié en ligne : on en ouvre un nouveau
                // uniquement s'il n'existe aucun dossier actif.
                if ($dossier) {
                    return $dossier->setAttribute('_ajout_refuse', true);
                }
                $dossier = Dossier::create([
                    'patient_id' => $user->id,
                    'code_acces' => $this->codes->codeAccesPatient(),
                    'pin' => $this->codes->pin(),
                    'statut' => StatutDossier::PreEnregistre,
                    'mode_admission' => 'en_ligne',
                    'gravite_declaree' => Gravite::from($data['gravite']),
                ]);
                $nouveau = true;
            }

            $dossier->symptomes()->create([
                'description' => $data['description'],
                'date_apparition' => $data['date_apparition'] ?? null,
                'gravite' => $data['gravite'],
                'source' => $data['source'] ?? 'clavier',
            ]);

            // Gravité déclarée = la plus haute déclarée
            $declaree = Gravite::from($data['gravite']);
            if (! $dossier->gravite_declaree || $declaree->weight() > $dossier->gravite_declaree->weight()) {
                $dossier->gravite_declaree = $declaree;
            }

            // Pré-analyse IA (sera recalculée au secrétariat)
            $dossier->load('symptomes', 'patient');
            $this->triage->appliquer($dossier);
            $dossier->save();

            $this->journal->log(
                $nouveau ? 'dossier.cree' : 'dossier.symptome',
                $nouveau ? 'Pré-enregistrement en ligne, code '.$dossier->code_acces.' généré' : 'Symptôme complémentaire déclaré en ligne',
                $dossier,
                $user
            );

            $dossier->setAttribute('_nouveau', $nouveau);

            return $dossier;
        });

        if ($dossier->getAttribute('_ajout_refuse')) {
            return redirect()->route('patient.dashboard')->with('warning', 'Votre dossier est déjà pris en charge par l\'hôpital : adressez-vous au personnel soignant pour tout nouveau symptôme.');
        }

        $this->prevenirSecretariat($dossier, (bool) $dossier->getAttribute('_nouveau'));

        return redirect()->route('patient.dossiers.pass', $dossier)->with(
            'success',
            $dossier->getAttribute('_nouveau')
                ? 'Vos symptômes ont été transmis. Voici votre code d\'accès unique à présenter au secrétariat.'
                : 'Symptôme ajouté à votre dossier en cours.'
        );
    }

    public function dossiers(): View
    {
        $dossiers = auth()->user()->dossiers()->with('bloc', 'medecin')->latest()->paginate(10);

        return view('patient.dossiers', compact('dossiers'));
    }

    public function showDossier(Dossier $dossier): View
    {
        $this->autoriser($dossier);
        $dossier->load('symptomes', 'bloc', 'medecin', 'ordonnances.lignes.medicament', 'examens', 'facture.lignes', 'facture.paiements', 'journal');

        return view('patient.dossier', compact('dossier'));
    }

    /** Pass de consultation : code d'accès unique, QR code et PIN. */
    public function pass(Dossier $dossier): View
    {
        $this->autoriser($dossier);

        return view('patient.pass', compact('dossier'));
    }

    /**
     * Le secrétariat est prévenu dès qu'un patient se pré-enregistre (ou complète ses symptômes) depuis son téléphone :
     * il sait qui arrive et avec quelle gravité déclarée. Le code d'accès reste masqué : le patient le donnera à l'accueil.
     */
    protected function prevenirSecretariat(Dossier $dossier, bool $nouveau): void
    {
        $dossier->loadMissing('patient');
        $gravite = $dossier->gravite();
        $niveau = match (true) {
            $gravite?->weight() >= 4 => 'danger',
            $gravite?->weight() >= 3 => 'warning',
            default => 'info',
        };
        $patient = $dossier->patient->name.($dossier->patient->age() !== null ? ' ('.$dossier->patient->age().' ans)' : '');
        $message = $nouveau
            ? $patient.' a déclaré ses symptômes en ligne'.($gravite ? ' — gravité déclarée : '.$gravite->label() : '').'. Code '.$dossier->codeMasque()
                .' : à son arrivée, saisissez son code d\'accès ou son PIN pour ouvrir le dossier.'
            : $patient.' a ajouté un symptôme à son dossier'.($gravite ? ' — gravité déclarée : '.$gravite->label() : '').' (code '.$dossier->codeMasque().').';

        Notification::send(User::role(Role::Secretaire)->actifs()->get(), EvenementDossier::pour(
            $dossier, $nouveau ? 'Nouveau patient pré-enregistré' : 'Symptôme ajouté en ligne', $message, route('secretariat.dashboard'), $niveau
        ));
    }

    protected function autoriser(Dossier $dossier): void
    {
        abort_unless($dossier->patient_id === auth()->id(), 403);
    }
}
