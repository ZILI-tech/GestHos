<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProfilSalarial;
use App\Models\User;
use App\Services\GrilleSalarialeService;
use App\Services\SalaireIaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Grille salariale (Super Admin) : le Directeur fixe le salaire de chaque employé, avec l'aide
 * de l'assistant IA. Le comptable voit la même grille en lecture seule.
 */
class SalaireController extends Controller
{
    public function __construct(protected GrilleSalarialeService $grille, protected SalaireIaService $ia) {}

    public function index(Request $request): View
    {
        return view('admin.salaires', $this->grille->donneesGrille($request->only('role', 'search', 'employe')) + ['modifiable' => true]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $data = $request->validate($this->regles());
        $data['inclus_paie'] = $request->boolean('inclus_paie');

        $changements = $this->grille->mettreAJour($user, $data, $request->user(), $data['motif'] ?? null, $request->input('source') === 'ia' ? 'ia' : 'manuel');

        return redirect()->route('admin.salaires.index', ['employe' => $user->id] + $request->only('role'))
            ->with('success', $changements ? 'Dossier salarial de '.$user->name.' mis à jour ('.count($changements).' modification(s), horodatée(s) et transmise(s) au comptable).' : 'Aucune modification pour '.$user->name.'.');
    }

    /** Suggestion de l'IA à partir des paramètres saisis dans le formulaire (sans enregistrer). */
    public function suggestion(Request $request, User $user): JsonResponse
    {
        abort_unless($user->isStaff(), 404);
        $data = $request->validate(array_intersect_key($this->regles(), array_flip([
            'niveau_etude', 'diplomes', 'statut_emploi', 'annees_experience', 'date_embauche', 'responsabilite', 'temps_travail',
        ])));

        return response()->json($this->ia->suggerer($user->loadMissing('profilSalarial'), $data));
    }

    protected function regles(): array
    {
        return [
            'salaire_base' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'prime_garde_unitaire' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'inclus_paie' => ['nullable', 'boolean'],
            'niveau_etude' => ['nullable', Rule::in(array_keys(ProfilSalarial::NIVEAUX))],
            'diplomes' => ['nullable', 'string', 'max:2000'],
            'statut_emploi' => ['required', Rule::in(array_keys(ProfilSalarial::STATUTS))],
            'annees_experience' => ['required', 'integer', 'min:0', 'max:60'],
            'date_embauche' => ['nullable', 'date', 'before_or_equal:today'],
            'responsabilite' => ['required', Rule::in(array_keys(ProfilSalarial::RESPONSABILITES))],
            'temps_travail' => ['required', 'integer', 'min:10', 'max:100'],
            'specialite' => ['nullable', 'string', 'max:255'],
            'mode_versement' => ['required', Rule::in(array_keys(ProfilSalarial::MODES_VERSEMENT))],
            'coordonnees_versement' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'motif' => ['nullable', 'string', 'max:255'],
        ];
    }
}
