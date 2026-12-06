<?php

namespace App\Http\Controllers;

use App\Models\Facture;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Suivi des paiements des patients (caisse et comptabilité) : pour chaque patient, ce qu'il doit
 * (reste à charge après assurance), ce qu'il a payé, ce qu'il reste à payer, et s'il est soldé.
 */
class SuiviPaiementsController extends Controller
{
    public function index(Request $request): View
    {
        $filtre = $request->input('etat', 'non_soldes');
        $recherche = trim((string) $request->input('search', ''));
        $espace = $request->routeIs('compta.*') ? 'compta' : 'caisse';

        $base = Facture::query()
            ->join('dossiers', 'dossiers.id', '=', 'factures.dossier_id')
            ->join('users', 'users.id', '=', 'dossiers.patient_id')
            ->whereIn('factures.statut', ['emise', 'partielle', 'payee'])
            ->when($recherche !== '', fn ($q) => $q->where(fn ($qq) => $qq->where('users.name', 'like', "%$recherche%")
                ->orWhere('users.telephone', 'like', "%$recherche%")->orWhere('factures.numero', 'like', "%$recherche%")));

        $resteSql = 'SUM(factures.reste_a_charge - factures.montant_paye)';
        $patients = $base->clone()
            ->selectRaw("users.id as patient_id, users.name as patient_nom, users.telephone as patient_telephone,
                COUNT(factures.id) as nb_factures, SUM(factures.total) as total_facture, SUM(factures.part_assurance) as part_assurance,
                SUM(factures.reste_a_charge) as a_payer, SUM(factures.montant_paye) as paye, $resteSql as reste,
                MAX(factures.emise_at) as derniere_facture")
            ->groupBy('users.id', 'users.name', 'users.telephone')
            ->when($filtre === 'non_soldes', fn ($q) => $q->havingRaw("$resteSql > 0.009"))
            ->when($filtre === 'soldes', fn ($q) => $q->havingRaw("$resteSql <= 0.009"))
            ->orderByRaw("$resteSql DESC")->orderByDesc('derniere_facture')
            ->paginate(20)->withQueryString();

        // Détail des factures des patients affichés
        $factures = Facture::with(['dossier:id,patient_id,code_acces', 'paiements:id,facture_id,montant,mode,created_at'])
            ->whereIn('statut', ['emise', 'partielle', 'payee'])
            ->whereHas('dossier', fn ($q) => $q->whereIn('patient_id', $patients->pluck('patient_id')))
            ->latest('emise_at')->get()
            ->groupBy(fn (Facture $f) => $f->dossier->patient_id);

        $totaux = $base->clone()->selectRaw("SUM(factures.reste_a_charge) as a_payer, SUM(factures.montant_paye) as paye, $resteSql as reste,
            SUM(CASE WHEN factures.statut = 'payee' THEN 1 ELSE 0 END) as nb_soldees, COUNT(factures.id) as nb")->first();

        return view('paiements.suivi', compact('patients', 'factures', 'totaux', 'filtre', 'espace'));
    }
}
