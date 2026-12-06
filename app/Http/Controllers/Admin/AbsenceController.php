<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DemandeAbsence;
use App\Services\AbsenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Congés et permissions (Directeur) : demandes urgentes en rouge en tête de page, autres demandes en attente,
 * collègues du même service déjà absents sur la période (pour décider), absences en cours et historique.
 */
class AbsenceController extends Controller
{
    public function __construct(protected AbsenceService $absences) {}

    public function index(Request $request): View
    {
        $enAttente = DemandeAbsence::with('user.bloc')->enAttente()->orderByDesc('urgente')->orderBy('date_debut')->get();

        // Pour chaque demande : collègues du même rôle (et du même bloc s'il y en a un) absents sur la même période
        $conflits = [];
        foreach ($enAttente as $d) {
            $conflits[$d->id] = DemandeAbsence::with('user')->accordeesSur($d->date_debut, $d->date_fin)
                ->where('user_id', '!=', $d->user_id)
                ->whereHas('user', function ($q) use ($d) {
                    $q->where('role', $d->user->role instanceof \BackedEnum ? $d->user->role->value : $d->user->role);
                    if ($d->user->bloc_id) {
                        $q->where('bloc_id', $d->user->bloc_id);
                    }
                })->get();
        }

        $absents = DemandeAbsence::with('user.bloc')->accordeesSur(today(), today()->addDays(14))->orderBy('date_debut')->get();
        $traitees = DemandeAbsence::with('user', 'decideur')->whereIn('statut', ['approuvee', 'refusee', 'annulee'])
            ->latest('updated_at')->paginate(20);

        return view('admin.absences', [
            'urgentes' => $enAttente->where('urgente', true)->values(),
            'normales' => $enAttente->where('urgente', false)->values(),
            'conflits' => $conflits, 'absents' => $absents, 'traitees' => $traitees,
            'selection' => (int) $request->input('demande'),
        ]);
    }

    public function decider(Request $request, DemandeAbsence $demande): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accorder,refuser'],
            'commentaire' => ['nullable', 'string', 'max:1000', 'required_if:decision,refuser'],
        ], ['commentaire.required_if' => 'Indiquez le motif du refus.']);

        try {
            $this->absences->decider($demande, $data['decision'] === 'accorder', $data['commentaire'] ?? null, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['decision' => $e->getMessage()]);
        }

        return redirect()->route('admin.absences.index')->with('success', 'Demande '.$demande->numero.' de '.$demande->user->name.' '
            .($data['decision'] === 'accorder' ? 'accordée' : 'refusée').' : l\'employé est prévenu.');
    }
}
