<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bloc;
use App\Services\JournalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BlocController extends Controller
{
    public const TYPES = [
        'urgences' => 'Urgences', 'medecine_generale' => 'Médecine générale', 'cardiologie' => 'Cardiologie',
        'pediatrie' => 'Pédiatrie', 'maternite' => 'Maternité / Gynécologie', 'chirurgie' => 'Chirurgie',
        'traumatologie' => 'Traumatologie / Orthopédie', 'pneumologie' => 'Pneumologie', 'gastro' => 'Gastro-entérologie',
        'neurologie' => 'Neurologie', 'infectiologie' => 'Infectiologie', 'dermatologie' => 'Dermatologie',
        'ophtalmologie' => 'Ophtalmologie', 'orl' => 'ORL', 'general' => 'Polyvalent',
    ];

    public function __construct(protected JournalService $journal) {}

    public function index(): View
    {
        $blocs = Bloc::withCount(['users', 'medecins', 'lits', 'dossiersOccupants'])->orderBy('nom')->get();

        return view('admin.blocs', ['blocs' => $blocs, 'types' => self::TYPES]);
    }

    public function show(Bloc $bloc): View
    {
        $bloc->load(['users' => fn ($q) => $q->orderBy('name'), 'lits.dossier.patient', 'dossiersOccupants.patient']);
        $journal = $bloc->journal()->with('user')->latest('created_at')->limit(30)->get();

        return view('admin.bloc', ['bloc' => $bloc, 'types' => self::TYPES, 'journal' => $journal]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->valider($request);
        $data['code'] = Str::upper($data['code'] ?: Str::substr(Str::slug($data['nom'], ''), 0, 4));
        $request->validate(['code' => 'unique:blocs,code'], [], []);
        if (Bloc::where('code', $data['code'])->exists()) {
            return back()->withErrors(['code' => 'Ce code de bloc existe déjà.'])->withInput();
        }
        $bloc = Bloc::create($data);
        $this->journal->log('bloc.cree', 'Bloc « '.$bloc->nom.' » créé (capacité '.$bloc->capacite.')', null, null, [], $bloc->id);

        return redirect()->route('admin.blocs.show', $bloc)->with('success', 'Bloc créé. Affectez-lui des médecins et des lits.');
    }

    public function update(Request $request, Bloc $bloc): RedirectResponse
    {
        $data = $this->valider($request, $bloc);
        $data['code'] = Str::upper($data['code']);
        $data['actif'] = $request->boolean('actif', true);
        $bloc->update($data);
        $this->journal->log('bloc.modifie', 'Bloc « '.$bloc->nom.' » mis à jour', null, null, [], $bloc->id);

        return back()->with('success', 'Bloc mis à jour.');
    }

    public function destroy(Bloc $bloc): RedirectResponse
    {
        if ($bloc->dossiersOccupants()->exists()) {
            return back()->withErrors(['bloc' => 'Impossible : des patients sont encore présents dans ce bloc.']);
        }
        $bloc->update(['actif' => false]);
        $this->journal->log('bloc.desactive', 'Bloc « '.$bloc->nom.' » désactivé', null, null, [], $bloc->id);

        return redirect()->route('admin.blocs.index')->with('success', 'Bloc désactivé (historique conservé).');
    }

    /** Création en série de lits : préfixe + nombre. */
    public function storeLits(Request $request, Bloc $bloc): RedirectResponse
    {
        $data = $request->validate([
            'prefixe' => ['nullable', 'string', 'max:10'],
            'nombre' => ['required', 'integer', 'min:1', 'max:60'],
            'chambre' => ['nullable', 'string', 'max:20'],
        ]);
        $existants = $bloc->lits()->count();
        $prefixe = $data['prefixe'] ?? $bloc->code.'-';
        $crees = 0;
        for ($i = 1; $i <= $data['nombre']; $i++) {
            $numero = $prefixe.str_pad((string) ($existants + $i), 2, '0', STR_PAD_LEFT);
            if (! $bloc->lits()->where('numero', $numero)->exists()) {
                $bloc->lits()->create(['numero' => $numero, 'chambre' => $data['chambre'] ?? null, 'statut' => 'libre']);
                $crees++;
            }
        }

        return back()->with('success', $crees.' lit(s) ajouté(s).');
    }

    protected function valider(Request $request, ?Bloc $bloc = null): array
    {
        return $request->validate([
            'nom' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:20', $bloc ? 'unique:blocs,code,'.$bloc->id : 'nullable'],
            'type' => ['required', 'in:'.implode(',', array_keys(self::TYPES))],
            'description' => ['nullable', 'string', 'max:255'],
            'capacite' => ['required', 'integer', 'min:1', 'max:500'],
            'etage' => ['nullable', 'string', 'max:30'],
            'couleur' => ['nullable', 'string', 'max:20'],
        ]);
    }
}
