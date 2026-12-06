<?php

namespace App\Http\Controllers\Compta;

use App\Http\Controllers\Controller;
use App\Services\GrilleSalarialeService;
use App\Services\PaieService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Personnel & salaires (comptable) : la grille salariale fixée par le Directeur, en lecture seule
 * (toute modification du Directeur y apparaît immédiatement), avec le bouton « Avance sur salaire ».
 */
class PersonnelController extends Controller
{
    public function index(Request $request, GrilleSalarialeService $grille, PaieService $paie): View
    {
        $donnees = $grille->donneesGrille($request->only('role', 'search', 'employe'));
        $moisRetenue = $paie->premierMoisOuvert(now());

        return view('compta.personnel', $donnees + ['modifiable' => false, 'moisRetenue' => $moisRetenue]);
    }
}
