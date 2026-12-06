<?php

namespace App\Http\Controllers;

use App\Models\AvanceSalaire;
use App\Models\BulletinPaie;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Documents imprimables de la paie : bulletin de salaire et demande d'avance sur salaire.
 */
class PaieDocumentController extends Controller
{
    /** Bulletin : l'employé (une fois annoncé), le comptable et le Directeur. */
    public function bulletin(Request $request, BulletinPaie $bulletin): View
    {
        $user = $request->user();
        $gestion = $user->hasRole('comptable', 'superadmin');
        abort_unless($gestion || ($bulletin->user_id === $user->id && $bulletin->estAnnonce()), 403);
        $bulletin->load('user.profilSalarial', 'user.bloc', 'periode', 'avancesRetenues', 'annoncePar');

        return view('paie.bulletin', compact('bulletin'));
    }

    /** Document de demande d'avance : comptable et Directeur (et l'employé concerné). */
    public function avance(Request $request, AvanceSalaire $avance): View
    {
        $user = $request->user();
        abort_unless($user->hasRole('comptable', 'superadmin') || $avance->user_id === $user->id, 403);
        $avance->load('user.profilSalarial', 'user.bloc', 'demandeur', 'decideur', 'verseePar');
        $autres = AvanceSalaire::where('user_id', $avance->user_id)->where('id', '!=', $avance->id)
            ->whereIn('statut', ['approuvee', 'deduite'])->where('created_at', '>=', now()->subYear())->latest()->get();

        return view('paie.avance-document', compact('avance', 'autres'));
    }
}
