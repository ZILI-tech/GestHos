<?php

namespace App\Http\Controllers\Labo;

use App\Http\Controllers\Controller;
use App\Models\DemandeExamen;
use App\Notifications\EvenementDossier;
use App\Services\FacturationService;
use App\Services\JournalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LaboController extends Controller
{
    public function __construct(protected JournalService $journal) {}

    public function dashboard(): View
    {
        $enAttente = DemandeExamen::with('dossier.patient', 'medecin')->where('statut', 'en_attente')->priorise()->get();
        $enCours = DemandeExamen::with('dossier.patient', 'medecin')->where('statut', 'en_cours')->orderBy('prise_en_charge_at')->get();
        $publieesJour = DemandeExamen::with('dossier.patient')->where('statut', 'publiee')->whereDate('publiee_at', today())->latest('publiee_at')->limit(8)->get();

        $stats = [
            'attente' => $enAttente->count(),
            'urgentes' => $enAttente->where('priorite', 'urgente')->count(),
            'en_cours' => $enCours->count(),
            'publiees_jour' => DemandeExamen::where('statut', 'publiee')->whereDate('publiee_at', today())->count(),
            'labo' => $enAttente->where('type', 'laboratoire')->count(),
            'radio' => $enAttente->where('type', 'radiologie')->count(),
        ];

        return view('labo.dashboard', compact('enAttente', 'enCours', 'publieesJour', 'stats'));
    }

    public function index(Request $request): View
    {
        $q = DemandeExamen::with('dossier.patient', 'medecin', 'laborantin')->latest();
        if ($request->filled('statut')) {
            $q->where('statut', $request->statut);
        }
        if ($request->filled('type')) {
            $q->where('type', $request->type);
        }
        $demandes = $q->paginate(20)->withQueryString();

        return view('labo.demandes', compact('demandes'));
    }

    public function show(DemandeExamen $demande): View
    {
        $demande->load('dossier.patient', 'dossier.bloc', 'medecin', 'laborantin');
        $historique = DemandeExamen::where('dossier_id', $demande->dossier_id)->where('id', '!=', $demande->id)->latest()->get();

        return view('labo.demande', compact('demande', 'historique'));
    }

    public function prendre(DemandeExamen $demande): RedirectResponse
    {
        if ($demande->statut !== 'en_attente') {
            return back()->withErrors(['statut' => 'Cette demande est déjà prise en charge.']);
        }
        if ((float) $demande->prix <= 0) {
            return redirect()->route('labo.demandes.show', $demande)
                ->withErrors(['prix' => 'Examen hors catalogue : indiquez son tarif avant de le prendre en charge.']);
        }
        $demande->update(['statut' => 'en_cours', 'laborantin_id' => auth()->id(), 'prise_en_charge_at' => now()]);
        $this->journal->log('examen.en_cours', 'Examen « '.$demande->libelle.' » pris en charge par le plateau technique', $demande->dossier);
        $this->signalerCaisse($demande);

        return back()->with('success', 'Examen pris en charge.');
    }

    /** Examen hors catalogue (prix 0) : le plateau technique fixe son tarif avant de le réaliser. */
    public function tarif(Request $request, DemandeExamen $demande): RedirectResponse
    {
        if ($demande->statut !== 'en_attente') {
            return back()->withErrors(['prix' => 'Le tarif ne se modifie plus une fois l\'examen pris en charge.']);
        }
        $data = $request->validate(['prix' => ['required', 'integer', 'min:1', 'max:100000000']]);
        $demande->update(['prix' => FacturationService::franc((float) $data['prix'])]);
        $this->journal->log('examen.tarif', 'Tarif de l\'examen hors catalogue « '.$demande->libelle.' » fixé à '.FacturationService::montant((float) $demande->prix), $demande->dossier);

        return back()->with('success', 'Tarif enregistré.');
    }

    /** Prévient la caisse qu'un examen est à facturer (une seule fois, à la prise en charge ou à la publication directe). */
    protected function signalerCaisse(DemandeExamen $demande): void
    {
        $d = $demande->dossier;
        app(FacturationService::class)->signalerCaisse($d, 'Examen à facturer',
            $d->patient->name.' ('.$d->code_acces.') — '.$demande->libelle.' ('.$demande->typeLabel().') : '.FacturationService::montant((float) $demande->prix));
    }

    /** Publication du compte-rendu : intégré au dossier patient, médecin prescripteur notifié. */
    public function publier(Request $request, DemandeExamen $demande): RedirectResponse
    {
        if (! in_array($demande->statut, ['en_attente', 'en_cours'], true)) {
            return back()->withErrors(['statut' => 'Cette demande est déjà publiée ou annulée.']);
        }
        $data = $request->validate([
            'resultat' => ['required', 'string', 'max:10000'],
            'interpretation' => ['nullable', 'string', 'max:5000'],
            'fichier' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,dcm'],
            // Examen hors catalogue : le tarif est exigé pour que la caisse puisse le facturer
            'prix' => [(float) $demande->prix <= 0 ? 'required' : 'nullable', 'integer', 'min:1', 'max:100000000'],
        ]);
        $etaitEnAttente = $demande->statut === 'en_attente';
        if ((float) $demande->prix <= 0) {
            $demande->prix = FacturationService::franc((float) $data['prix']);
        }

        $path = $request->hasFile('fichier') ? $request->file('fichier')->store('examens', 'public') : null;

        $demande->update([
            'statut' => 'publiee',
            'resultat' => $data['resultat'],
            'interpretation' => $data['interpretation'] ?? null,
            'fichier_path' => $path ?? $demande->fichier_path,
            'laborantin_id' => $demande->laborantin_id ?? auth()->id(),
            'prise_en_charge_at' => $demande->prise_en_charge_at ?? now(),
            'publiee_at' => now(),
        ]);

        $d = $demande->dossier->fresh(['patient', 'medecin']);
        $this->journal->log('examen.publie', 'Compte-rendu publié : '.$demande->libelle, $d);

        // Publication directe (sans prise en charge préalable) : la caisse n'a pas encore été prévenue
        if ($etaitEnAttente) {
            $this->signalerCaisse($demande);
        }

        // Le résultat va au médecin qui suit le patient aujourd'hui (le patient a pu être transféré depuis la demande)
        $prescripteur = $demande->medecin;
        $traitant = $d->medecin ?? $prescripteur;
        $traitant?->notify(EvenementDossier::pour($d, 'Résultat disponible',
            $demande->libelle.' — '.$d->patient->name.($prescripteur && $traitant->isNot($prescripteur) ? ' (demandé par le Dr '.$prescripteur->name.')' : ''),
            route('medecin.dossiers.show', $d), 'success'));
        if ($prescripteur && $traitant && $traitant->isNot($prescripteur)) {
            $prescripteur->notify(EvenementDossier::pour($d, 'Résultat transmis au Dr '.$traitant->name,
                'Le résultat de l\'examen « '.$demande->libelle.' » que vous avez demandé pour '.$d->patient->name.' a été transmis au Dr '.$traitant->name.', à qui vous avez transféré le patient.',
                route('medecin.dashboard'), 'info'));
        }

        return redirect()->route('labo.dashboard')->with('success', 'Compte-rendu publié et transmis au Dr '.($traitant?->name ?? '—').'.');
    }
}
