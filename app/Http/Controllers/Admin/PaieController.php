<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AvanceSalaire;
use App\Models\PeriodePaie;
use App\Services\PaieService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Validation de la paie par le Directeur : primes, retenues, date de disponibilité de chaque salaire.
 */
class PaieController extends Controller
{
    public function __construct(protected PaieService $paie) {}

    public function index(): View
    {
        $periodes = PeriodePaie::withCount('bulletins')->withSum('bulletins', 'net_a_payer')->with('soumisePar', 'valideePar')->latest('mois')->paginate(12);
        $avancesEnAttente = AvanceSalaire::where('statut', 'en_attente')->count();

        return view('admin.paie.index', compact('periodes', 'avancesEnAttente'));
    }

    public function show(PeriodePaie $periode): View
    {
        $periode->load('bulletins.user.bloc', 'bulletins.avancesRetenues', 'bulletins.ajustePar', 'bulletins.annoncePar', 'generePar', 'soumisePar', 'valideePar');
        $periode->setRelation('bulletins', $periode->bulletins->sortBy(fn ($b) => mb_strtolower($b->user->name))->values());

        return view('admin.paie.show', compact('periode'));
    }

    public function update(Request $request, PeriodePaie $periode): RedirectResponse
    {
        $data = $request->validate([
            'lignes' => ['required', 'array'],
            'lignes.*.prime' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'lignes.*.prime_motif' => ['nullable', 'string', 'max:255'],
            'lignes.*.gardes' => ['nullable', 'integer', 'min:0', 'max:31'],
            'lignes.*.retenue' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'lignes.*.retenue_motif' => ['nullable', 'string', 'max:255'],
            'lignes.*.date_disponibilite' => ['nullable', 'date'],
        ]);

        try {
            $n = $this->paie->ajuster($periode, $data['lignes'], $request->user());
            if ($request->input('action') === 'valider') {
                $this->paie->valider($periode->fresh(), $request->user());

                return redirect()->route('admin.paie.show', $periode)->with('success', 'Paie '.$periode->deMois().' validée. Le comptable pourra annoncer chaque salaire à la date choisie.');
            }
        } catch (RuntimeException $e) {
            return back()->withErrors(['paie' => $e->getMessage()])->withInput();
        }

        return back()->with('success', $n ? $n.' ligne(s) enregistrée(s).' : 'Aucune modification.');
    }

    public function renvoyer(Request $request, PeriodePaie $periode): RedirectResponse
    {
        $data = $request->validate(['commentaire' => ['required', 'string', 'min:3', 'max:1000']]);
        try {
            $this->paie->renvoyer($periode, $data['commentaire'], $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['paie' => $e->getMessage()]);
        }

        return redirect()->route('admin.paie.index')->with('success', 'Paie renvoyée au comptable pour correction.');
    }
}
