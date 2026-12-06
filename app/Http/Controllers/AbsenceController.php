<?php

namespace App\Http\Controllers;

use App\Models\DemandeAbsence;
use App\Services\AbsenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * « Congés & permissions » de l'employé : formulaire pré-rempli (identité, fonction, service), envoi direct
 * au Directeur, suivi des décisions, annulation d'une demande en attente, document imprimable.
 */
class AbsenceController extends Controller
{
    public function __construct(protected AbsenceService $absences) {}

    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()->isSuperAdmin()) {
            return redirect()->route('admin.absences.index'); // le Directeur décide, il ne fait pas de demande ici
        }
        $user = $request->user()->load('bloc', 'profilSalarial');
        $demandes = $user->demandesAbsence()->with('decideur')->latest()->get();
        $annee = now()->year;
        $joursAccordes = (float) $user->demandesAbsence()->where('statut', 'approuvee')->where('type', 'conge')
            ->whereYear('date_debut', $annee)->sum('nb_jours');

        return view('absences.index', [
            'user' => $user, 'demandes' => $demandes, 'joursAccordes' => $joursAccordes, 'annee' => $annee,
            'natures' => DemandeAbsence::NATURES, 'types' => DemandeAbsence::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = $request->input('type');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(DemandeAbsence::TYPES))],
            'nature' => ['required', Rule::in(array_keys(DemandeAbsence::NATURES[$type] ?? []))],
            'date_debut' => ['required', 'date', 'after_or_equal:today'],
            'date_fin' => ['required', 'date', 'after_or_equal:date_debut', 'before_or_equal:'.now()->addYear()->toDateString()],
            'heure_debut' => ['nullable', 'date_format:H:i'],
            'heure_fin' => ['nullable', 'date_format:H:i', 'required_with:heure_debut', 'after:heure_debut'],
            'motif' => ['required', 'string', 'min:5', 'max:2000'],
            'interim' => ['nullable', 'string', 'max:150'],
            'contact' => ['nullable', 'string', 'max:60'],
            'urgente' => ['nullable', 'boolean'],
        ], [
            'date_debut.after_or_equal' => 'La date de début ne peut pas être passée.',
            'date_fin.after_or_equal' => 'La date de fin doit être après la date de début.',
            'heure_fin.after' => 'L\'heure de fin doit être après l\'heure de début.',
            'nature.in' => 'Choisissez la nature de la demande.',
        ], ['motif' => 'motif', 'interim' => 'remplaçant']);

        try {
            $demande = $this->absences->demander($request->user(), $data);
        } catch (RuntimeException $e) {
            return back()->withErrors(['date_debut' => $e->getMessage()])->withInput();
        }

        return redirect()->route('absences.document', $demande)->with('success', 'Demande '.$demande->numero.' envoyée au Directeur'
            .($demande->urgente ? ' en urgence : il a reçu une alerte rouge.' : '. Vous serez prévenu de sa décision.'));
    }

    public function annuler(Request $request, DemandeAbsence $demande): RedirectResponse
    {
        try {
            $this->absences->annuler($demande, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['demande' => $e->getMessage()]);
        }

        return back()->with('success', 'Demande '.$demande->numero.' annulée.');
    }

    /** Document de la demande : l'employé concerné, le Directeur et la comptabilité. */
    public function document(Request $request, DemandeAbsence $demande): View
    {
        $user = $request->user();
        abort_unless($demande->user_id === $user->id || $user->hasRole('superadmin', 'comptable'), 403);
        $demande->load('user.bloc', 'user.profilSalarial', 'decideur');
        $historique = DemandeAbsence::where('user_id', $demande->user_id)->where('id', '!=', $demande->id)
            ->where('statut', 'approuvee')->whereYear('date_debut', $demande->date_debut->year)->orderBy('date_debut')->get();

        return view('absences.document', compact('demande', 'historique'));
    }
}
