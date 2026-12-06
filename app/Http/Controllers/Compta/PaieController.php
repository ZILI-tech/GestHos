<?php

namespace App\Http\Controllers\Compta;

use App\Http\Controllers\Controller;
use App\Models\PeriodePaie;
use App\Models\ProfilSalarial;
use App\Services\PaieService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Paie (comptable) : génération des salaires du mois, envoi au Directeur, puis annonce des salaires
 * validés à partir de la date choisie par le Directeur pour chaque employé.
 */
class PaieController extends Controller
{
    public function __construct(protected PaieService $paie) {}

    public function index(): View
    {
        $periodes = PeriodePaie::withCount('bulletins')->withSum('bulletins', 'net_a_payer')
            ->withCount(['bulletins as a_annoncer_count' => fn ($q) => $q->where('statut', 'valide')])
            ->with('generePar', 'valideePar')->latest('mois')->paginate(12);
        $moisSuggere = now()->startOfMonth();

        return view('compta.paie.index', compact('periodes', 'moisSuggere'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['mois' => ['required', 'date_format:Y-m']]);
        try {
            $periode = $this->paie->generer(Carbon::createFromFormat('Y-m-d', $data['mois'].'-01'), $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['mois' => $e->getMessage()]);
        }

        return redirect()->route('compta.paie.show', $periode)->with('success', 'Salaires '.$periode->deMois().' calculés. Vérifiez puis soumettez-les au directeur.');
    }

    public function show(PeriodePaie $periode): View
    {
        $periode->load('bulletins.user.bloc', 'bulletins.avancesRetenues', 'bulletins.annoncePar', 'generePar', 'soumisePar', 'valideePar');
        $periode->setRelation('bulletins', $periode->bulletins->sortBy(fn ($b) => mb_strtolower($b->user->name))->values());
        $modes = ProfilSalarial::MODES_VERSEMENT;
        $sansSalaire = $periode->estModifiableParComptable() ? $this->paie->employesSansSalaire() : collect();

        return view('compta.paie.show', compact('periode', 'modes', 'sansSalaire'));
    }

    public function recalculer(Request $request, PeriodePaie $periode): RedirectResponse
    {
        try {
            $this->paie->generer($periode->mois, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['paie' => $e->getMessage()]);
        }

        return back()->with('success', 'Salaires recalculés (grille salariale, jours de garde et avances à jour).');
    }

    public function soumettre(Request $request, PeriodePaie $periode): RedirectResponse
    {
        try {
            $this->paie->soumettre($periode, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['paie' => $e->getMessage()]);
        }

        return back()->with('success', 'Paie transmise au directeur pour validation.');
    }

    /** Annonce d'un salaire (bouton « Annoncer ») ou de la sélection (case « tout cocher »). */
    public function annoncer(Request $request, PeriodePaie $periode): RedirectResponse
    {
        $data = $request->validate([
            'bulletins' => ['required', 'array', 'min:1'],
            'bulletins.*' => ['integer'],
            'mode_versement' => ['nullable', Rule::in(array_keys(ProfilSalarial::MODES_VERSEMENT))],
        ], ['bulletins.required' => 'Cochez au moins un employé à annoncer.']);

        try {
            $r = $this->paie->annoncer($periode, $data['bulletins'], $data['mode_versement'] ?? null, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['bulletins' => $e->getMessage()]);
        }

        $message = $r['annonces'].' salaire(s) annoncé(s) : les employés ont été notifiés.';
        if ($r['ignores']) {
            return back()->with('success', $message)->with('warning', 'Pas encore annonçable(s) : '.implode(', ', $r['ignores']).'.');
        }

        return back()->with('success', $message);
    }
}
