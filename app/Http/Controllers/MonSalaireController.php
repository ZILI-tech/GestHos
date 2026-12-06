<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * « Mon salaire » : chaque membre du personnel voit ses salaires annoncés (viré / prêt),
 * ses jours de garde du mois et ses avances sur salaire.
 */
class MonSalaireController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load('profilSalarial');
        $bulletins = $user->bulletinsPaie()->where('bulletins_paie.statut', 'annonce')->with('periode', 'avancesRetenues')
            ->join('periodes_paie', 'periodes_paie.id', '=', 'bulletins_paie.periode_paie_id')
            ->orderByDesc('periodes_paie.mois')->select('bulletins_paie.*')->get();
        $avances = $user->avancesSalaire()->latest()->get();
        $joursGardeMois = $user->joursDeGarde(now());

        return view('salaire.mon', compact('user', 'bulletins', 'avances', 'joursGardeMois'));
    }
}
