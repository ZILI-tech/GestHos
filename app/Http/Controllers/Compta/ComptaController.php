<?php

namespace App\Http\Controllers\Compta;

use App\Http\Controllers\Controller;
use App\Models\AvanceSalaire;
use App\Models\BulletinPaie;
use App\Models\Facture;
use App\Models\FactureLigne;
use App\Models\Paiement;
use App\Models\PeriodePaie;
use App\Models\SessionCaisse;
use App\Services\TresorerieService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Comptabilité : consolidation financière en lecture seule (recettes, sessions, impayés).
 */
class ComptaController extends Controller
{
    public function dashboard(Request $request): View
    {
        $periode = $request->input('periode', 'mois');
        [$debut, $fin] = match ($periode) {
            'jour' => [today()->startOfDay(), today()->endOfDay()],
            'semaine' => [now()->startOfWeek(), now()->endOfWeek()],
            'annee' => [now()->startOfYear(), now()->endOfYear()],
            default => [now()->startOfMonth(), now()->endOfMonth()],
        };

        $paiements = Paiement::whereBetween('created_at', [$debut, $fin]);
        $factures = Facture::whereBetween('emise_at', [$debut, $fin]);

        $stats = [
            'recettes' => (float) $paiements->clone()->sum('montant'),
            'facture_total' => (float) $factures->clone()->sum('total'),
            'part_assurance' => (float) $factures->clone()->sum('part_assurance'),
            'reste_a_charge' => (float) $factures->clone()->sum('reste_a_charge'),
            'nb_factures' => $factures->clone()->count(),
            'nb_paiements' => $paiements->clone()->count(),
            'impayes' => (float) Facture::impayees()->selectRaw('SUM(reste_a_charge - montant_paye) as r')->value('r'),
            'nb_impayes' => Facture::impayees()->count(),
        ];

        $parMode = $paiements->clone()->selectRaw('mode, SUM(montant) as total, COUNT(*) as nb')->groupBy('mode')->get();

        $parType = FactureLigne::query()
            ->join('factures', 'factures.id', '=', 'facture_lignes.facture_id')
            ->whereBetween('factures.emise_at', [$debut, $fin])
            ->whereIn('factures.statut', ['emise', 'partielle', 'payee'])
            ->selectRaw('facture_lignes.type, SUM(facture_lignes.montant) as total, COUNT(*) as nb')
            ->groupBy('facture_lignes.type')->get();

        // Recettes journalières sur 14 jours pour la courbe
        $serie = Paiement::where('created_at', '>=', today()->subDays(13)->startOfDay())
            ->selectRaw('DATE(created_at) as jour, SUM(montant) as total')
            ->groupBy('jour')->pluck('total', 'jour');
        $courbe = collect(range(13, 0))->map(fn ($i) => [
            'jour' => today()->subDays($i)->format('d/m'),
            'total' => (float) ($serie[today()->subDays($i)->toDateString()] ?? 0),
        ]);

        $sessionsOuvertes = SessionCaisse::with('caissier')->where('statut', 'ouverte')->get();
        $dernieresSessions = SessionCaisse::with('caissier')->where('statut', 'fermee')->latest('fermee_at')->limit(6)->get();
        $ecarts = SessionCaisse::where('statut', 'fermee')->whereBetween('fermee_at', [$debut, $fin])->where('ecart', '!=', 0)->count();

        // Solde de chaque moyen de paiement : encaissements − décaissements (salaires, avances)
        $tresorerie = app(TresorerieService::class)->soldesParMode($debut, $fin);

        // Paie : mois en cours et actions en attente
        $paie = [
            'periode' => PeriodePaie::withCount('bulletins')->withSum('bulletins', 'net_a_payer')->whereDate('mois', now()->startOfMonth()->toDateString())->first(),
            'a_annoncer' => BulletinPaie::where('statut', 'valide')->whereDate('date_disponibilite', '<=', today())->count(),
            'avances_en_attente' => AvanceSalaire::where('statut', 'en_attente')->count(),
            'avances_a_verser' => AvanceSalaire::whereIn('statut', ['approuvee', 'deduite'])->whereNull('versee_at')->count(),
        ];

        return view('compta.dashboard', compact('periode', 'debut', 'fin', 'stats', 'parMode', 'parType', 'courbe', 'sessionsOuvertes', 'dernieresSessions', 'ecarts', 'tresorerie', 'paie'));
    }

    public function sessions(): View
    {
        $sessions = SessionCaisse::with('caissier', 'alerteVuePar')->withCount('paiements')->latest('ouverte_at')->paginate(25);

        return view('compta.sessions', compact('sessions'));
    }

    /** Alerte « caisse sous le fond initial » traitée (comptabilité ou direction). */
    public function alerteTraitee(SessionCaisse $session): \Illuminate\Http\RedirectResponse
    {
        abort_unless($session->sousFondInitial(), 404);
        if (! $session->alerte_vue_at) {
            $session->update(['alerte_vue_at' => now(), 'alerte_vue_par' => auth()->id()]);
            app(\App\Services\JournalService::class)->log('caisse.alerte_traitee', 'Alerte de caisse traitée : session #'.$session->id.' de '.$session->caissier?->name.' (manque '
                .number_format((float) $session->fond_initial - (float) $session->montant_compte, 0, ',', ' ').' '.config('gesthos.devise').' sur le fond)', null, auth()->user(), ['session_id' => $session->id]);
        }

        return back()->with('success', 'Alerte de caisse marquée comme traitée.');
    }

    public function factures(Request $request): View
    {
        $q = Facture::with('dossier.patient', 'dossier.bloc', 'venteComptoir')->latest('emise_at');
        if ($request->filled('statut')) {
            $q->where('statut', $request->statut);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $q->where(fn ($qq) => $qq->where('numero', 'like', "%$s%")->orWhereHas('dossier.patient', fn ($p) => $p->where('name', 'like', "%$s%"))
                ->orWhereHas('venteComptoir', fn ($v) => $v->where('client_nom', 'like', "%$s%")->orWhere('numero', 'like', "%$s%")));
        }
        $factures = $q->paginate(25)->withQueryString();
        $totaux = DB::table('factures')->whereIn('statut', ['emise', 'partielle', 'payee'])
            ->selectRaw('SUM(total) as total, SUM(montant_paye) as paye, SUM(part_assurance) as assurance')->first();

        return view('compta.factures', compact('factures', 'totaux'));
    }

    public function showFacture(Facture $facture): View
    {
        $facture->load('dossier.patient', 'dossier.bloc', 'dossier.medecin', 'venteComptoir.pharmacien', 'lignes', 'paiements.caissier', 'emetteur', 'evenements.user');

        return view('caisse.facture', ['facture' => $facture, 'session' => null, 'lectureSeule' => true]);
    }
}
