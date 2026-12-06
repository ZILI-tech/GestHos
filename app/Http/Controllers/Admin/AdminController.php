<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\StatutDossier;
use App\Http\Controllers\Controller;
use App\Models\Bloc;
use App\Models\Dossier;
use App\Models\Facture;
use App\Models\Garde;
use App\Models\JournalActivite;
use App\Models\MedicamentStock;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Console de supervision globale du Directeur (Super Admin).
 */
class AdminController extends Controller
{
    public function dashboard(Request $request): View
    {
        $filtres = $request->validate([
            'bloc_id' => ['nullable', 'exists:blocs,id'],
            'medecin_id' => ['nullable', 'exists:users,id'],
            'periode' => ['nullable', 'in:jour,semaine,mois,annee,tout'],
        ]);
        $periode = $filtres['periode'] ?? 'mois';
        $debut = match ($periode) {
            'jour' => today()->startOfDay(),
            'semaine' => now()->startOfWeek(),
            'annee' => now()->startOfYear(),
            'tout' => null,
            default => now()->startOfMonth(),
        };

        $base = Dossier::query()
            ->when($debut, fn ($q) => $q->where('created_at', '>=', $debut))
            ->when($filtres['bloc_id'] ?? null, fn ($q, $b) => $q->where('bloc_id', $b))
            ->when($filtres['medecin_id'] ?? null, fn ($q, $m) => $q->where('medecin_id', $m));

        $parStatut = $base->clone()->selectRaw('statut, COUNT(*) as n')->groupBy('statut')->pluck('n', 'statut');
        $stats = [
            'total' => $base->clone()->count(),
            'en_cours' => $parStatut[StatutDossier::EnCours->value] ?? 0,
            'gueris' => ($parStatut[StatutDossier::GueriLibere->value] ?? 0) + ($parStatut[StatutDossier::Clos->value] ?? 0),
            'en_suivi' => $parStatut[StatutDossier::GueriSuivi->value] ?? 0,
            'decedes' => $parStatut[StatutDossier::Decede->value] ?? 0,
            'attente' => ($parStatut[StatutDossier::Oriente->value] ?? 0) + ($parStatut[StatutDossier::Admis->value] ?? 0) + ($parStatut[StatutDossier::PreEnregistre->value] ?? 0),
            'personnel' => User::staff()->actifs()->count(),
            'en_garde' => Garde::whereNull('depart_at')->count(),
            'recettes' => (float) Paiement::when($debut, fn ($q) => $q->where('created_at', '>=', $debut))->sum('montant'),
            'impayes' => (float) Facture::impayees()->selectRaw('SUM(reste_a_charge - montant_paye) as r')->value('r'),
            'ruptures' => MedicamentStock::where('qte_stock_centrale', '<=', 0)->count(),
        ];

        $blocs = Bloc::where('actif', true)->withCount(['medecins'])->orderBy('nom')->get();
        $parBloc = $base->clone()->whereNotNull('bloc_id')->selectRaw('bloc_id, COUNT(*) as n')->groupBy('bloc_id')->pluck('n', 'bloc_id');

        $parMedecin = $base->clone()->whereNotNull('medecin_id')
            ->selectRaw('medecin_id, COUNT(*) as n, SUM(statut IN ("gueri_libere","clos")) as gueris, SUM(statut = "gueri_suivi") as suivi, SUM(statut = "decede") as decedes, SUM(statut = "en_cours") as en_cours')
            ->groupBy('medecin_id')->orderByDesc('n')->limit(10)->get()->load('medecin');

        $medecins = User::role(Role::Medecin)->orderBy('name')->get(['id', 'name']);
        $journal = JournalActivite::with('user', 'bloc')->latest('created_at')->limit(12)->get();

        // Délai moyen d'attente (orientation → prise en charge) en minutes
        $delaiMoyen = $base->clone()->whereNotNull('taken_at')->whereNotNull('oriented_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, oriented_at, taken_at)) as d')->value('d');

        // Pathologies les plus fréquentes (codification CIM-11) sur la période et les filtres
        $pathologies = $base->clone()->whereNotNull('code_cim')->where('code_cim', '!=', '')
            ->selectRaw('code_cim, MAX(libelle_cim) as libelle, COUNT(*) as n')
            ->groupBy('code_cim')->orderByDesc('n')->limit(10)->get();
        $totalCodes = $base->clone()->whereNotNull('code_cim')->where('code_cim', '!=', '')->count();

        // Salaires : validations en attente du Directeur
        $aValider = [
            'paies' => \App\Models\PeriodePaie::where('statut', 'soumise')->get(),
            'avances' => \App\Models\AvanceSalaire::where('statut', 'en_attente')->count(),
            'absences' => \App\Models\DemandeAbsence::where('statut', 'en_attente')->count(),
            'urgentes' => \App\Models\DemandeAbsence::with('user')->where('statut', 'en_attente')->where('urgente', true)->orderBy('date_debut')->get(),
        ];

        return view('admin.dashboard', compact('stats', 'blocs', 'parBloc', 'parMedecin', 'medecins', 'journal', 'filtres', 'periode', 'delaiMoyen', 'parStatut', 'pathologies', 'totalCodes', 'aValider'));
    }

    public function journal(Request $request): View
    {
        $q = JournalActivite::with('user', 'bloc', 'dossier')->latest('created_at');
        if ($request->filled('bloc_id')) {
            $q->where('bloc_id', $request->bloc_id);
        }
        if ($request->filled('action')) {
            $q->where('action', 'like', $request->action.'%');
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $q->where(fn ($qq) => $qq->where('description', 'like', "%$s%")->orWhere('patient_nom', 'like', "%$s%")->orWhere('medecin_nom', 'like', "%$s%"));
        }
        if ($request->filled('date')) {
            $q->whereDate('created_at', $request->date);
        }
        $entrees = $q->paginate(40)->withQueryString();
        $blocs = Bloc::orderBy('nom')->get(['id', 'nom']);
        $familles = JournalActivite::selectRaw("SUBSTRING_INDEX(action, '.', 1) as f")->distinct()->pluck('f');

        return view('admin.journal', compact('entrees', 'blocs', 'familles'));
    }

    public function gardes(Request $request): View
    {
        $enCours = Garde::with('user.bloc')->whereNull('depart_at')->orderBy('arrivee_at')->get();
        $historique = Garde::with('user.bloc')->whereNotNull('depart_at')->latest('arrivee_at')->paginate(30);
        $heuresParAgent = Garde::whereNotNull('depart_at')->where('arrivee_at', '>=', now()->startOfMonth())
            ->selectRaw('user_id, SUM(TIMESTAMPDIFF(MINUTE, arrivee_at, depart_at)) as minutes, COUNT(*) as n')
            ->groupBy('user_id')->orderByDesc('minutes')->get()->load('user');

        return view('admin.gardes', compact('enCours', 'historique', 'heuresParAgent'));
    }

    /**
     * Prédiction d'affluence : moyenne des admissions par jour de semaine et par tranche horaire
     * sur les 12 dernières semaines, projetée sur les 7 prochains jours.
     */
    public function affluence(): View
    {
        $depuis = now()->subWeeks(12)->startOfDay();
        $historique = Dossier::where('created_at', '>=', $depuis)
            ->selectRaw('DAYOFWEEK(created_at) as dow, HOUR(created_at) as h, COUNT(*) as n')
            ->groupBy('dow', 'h')->get();

        $semaines = max(1, (int) ceil($depuis->diffInDays(now()) / 7));
        $parJour = [];
        $parHeure = array_fill(0, 24, 0.0);
        foreach ($historique as $row) {
            $parJour[$row->dow] = ($parJour[$row->dow] ?? 0) + $row->n;
            $parHeure[(int) $row->h] += $row->n;
        }
        $jours = [1 => 'Dimanche', 2 => 'Lundi', 3 => 'Mardi', 4 => 'Mercredi', 5 => 'Jeudi', 6 => 'Vendredi', 7 => 'Samedi'];

        $previsions = collect(range(0, 6))->map(function ($i) use ($parJour, $semaines, $jours) {
            $date = today()->addDays($i);
            $dow = (int) $date->format('w') + 1;
            $moy = round(($parJour[$dow] ?? 0) / $semaines, 1);

            return ['date' => $date, 'jour' => $jours[$dow], 'prevision' => $moy,
                'niveau' => $moy >= 15 ? 'forte' : ($moy >= 7 ? 'moyenne' : 'faible')];
        });
        $heuresPic = collect($parHeure)->map(fn ($n, $h) => ['h' => $h, 'moy' => round($n / max(1, $semaines * 7), 2)])
            ->sortByDesc('moy')->take(4)->values();
        $total = $historique->sum('n');

        $blocsCharge = Bloc::where('actif', true)->get()->map(fn ($b) => [
            'bloc' => $b, 'occupation' => $b->tauxOccupation(), 'medecins' => $b->medecinsActifs(), 'total_medecins' => $b->medecins()->count(),
        ]);

        return view('admin.affluence', compact('previsions', 'parHeure', 'heuresPic', 'total', 'semaines', 'blocsCharge'));
    }

    public function dossiers(Request $request): View
    {
        $q = Dossier::with('patient', 'bloc', 'medecin')->latest();
        foreach (['statut', 'bloc_id', 'medecin_id'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->$f);
            }
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $q->where(fn ($qq) => $qq->where('code_acces', 'like', "%$s%")->orWhereHas('patient', fn ($p) => $p->where('name', 'like', "%$s%")));
        }
        $dossiers = $q->paginate(25)->withQueryString();
        $blocs = Bloc::orderBy('nom')->get(['id', 'nom']);
        $medecins = User::role(Role::Medecin)->orderBy('name')->get(['id', 'name']);

        return view('admin.dossiers', compact('dossiers', 'blocs', 'medecins'));
    }

    public function showDossier(Dossier $dossier): View
    {
        $dossier->load('patient', 'symptomes', 'bloc', 'blocSuggere', 'medecin', 'secretaire', 'constantes.auteur', 'ordonnances.lignes.medicament', 'examens.laborantin', 'facture.lignes', 'facture.paiements', 'journal.user', 'lit');

        return view('dossiers.show', ['dossier' => $dossier, 'mode' => 'admin']);
    }
}
