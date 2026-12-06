<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Bloc;
use App\Models\User;
use App\Services\CodeGenerator;
use App\Services\JournalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Gestion des comptes du personnel : création exclusive par le Super Admin
 * avec e-mail, code unique d'accès et mot de passe (cahier des charges §2.2).
 */
class PersonnelController extends Controller
{
    public function __construct(protected CodeGenerator $codes, protected JournalService $journal) {}

    public function index(Request $request): View
    {
        $q = User::staff()->with('bloc')->orderBy('role')->orderBy('name');
        if ($request->filled('role')) {
            $q->where('role', $request->role);
        }
        if ($request->filled('bloc_id')) {
            $q->where('bloc_id', $request->bloc_id);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $q->where(fn ($qq) => $qq->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%")->orWhere('code_unique_acces', 'like', "%$s%"));
        }
        $personnel = $q->paginate(25)->withQueryString();
        $blocs = Bloc::where('actif', true)->orderBy('nom')->get();
        $roles = Role::creatable();
        $compteurs = User::staff()->selectRaw('role, COUNT(*) as n')->groupBy('role')->pluck('n', 'role');

        return view('admin.personnel', compact('personnel', 'blocs', 'roles', 'compteurs'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', 'in:'.implode(',', array_map(fn ($r) => $r->value, Role::creatable()))],
            'bloc_id' => ['nullable', 'exists:blocs,id'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);
        $role = Role::from($data['role']);
        if ($role === Role::Medecin && empty($data['bloc_id'])) {
            return back()->withErrors(['bloc_id' => 'Un médecin doit être affecté à un bloc.'])->withInput();
        }

        $motDePasse = ($data['password'] ?? null) ?: $this->codes->motDePasseProvisoire();
        $code = $this->codes->codeAccesPersonnel($role);

        $user = User::create([
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'password' => $motDePasse,
            'role' => $role->value,
            'code_unique_acces' => $code,
            'bloc_id' => $data['bloc_id'] ?? null,
            'telephone' => $data['telephone'] ?? null,
            'email_verified_at' => now(),
        ]);

        $this->journal->log('personnel.cree', 'Compte '.$role->label().' créé pour '.$user->name.' (code '.$code.')', null, null, ['user_id' => $user->id], $user->bloc_id);

        // Les identifiants ne sont affichés qu'une seule fois, au directeur, pour transmission au collaborateur.
        return redirect()->route('admin.personnel.index')->with([
            'success' => 'Compte créé pour '.$user->name.'.',
            'identifiants' => ['nom' => $user->name, 'email' => $user->email, 'code' => $code, 'password' => $motDePasse, 'role' => $role->label()],
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if($user->isPatient(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'role' => ['required', 'in:'.implode(',', array_map(fn ($r) => $r->value, Role::staff()))],
            'bloc_id' => ['nullable', 'exists:blocs,id'],
            'telephone' => ['nullable', 'string', 'max:30'],
        ]);
        if ($user->id === auth()->id() && $data['role'] !== Role::SuperAdmin->value) {
            return back()->withErrors(['role' => 'Vous ne pouvez pas retirer votre propre rôle de directeur.']);
        }
        $ancienRole = $user->roleEnum();
        $user->update($data + ['email' => Str::lower($data['email'])]);
        if ($ancienRole !== $user->roleEnum()) {
            $user->update(['code_unique_acces' => $this->codes->codeAccesPersonnel($user->roleEnum())]);
        }
        $this->journal->log('personnel.modifie', 'Compte de '.$user->name.' mis à jour ('.$user->roleLabel().')', null, null, ['user_id' => $user->id], $user->bloc_id);

        return back()->with('success', 'Compte mis à jour.'.($ancienRole !== $user->roleEnum() ? ' Nouveau code d\'accès : '.$user->code_unique_acces : ''));
    }

    public function toggle(User $user): RedirectResponse
    {
        abort_if($user->isPatient(), 404);
        if ($user->id === auth()->id()) {
            return back()->withErrors(['actif' => 'Vous ne pouvez pas désactiver votre propre compte.']);
        }
        $user->update(['actif' => ! $user->actif]);
        $this->journal->log($user->actif ? 'personnel.active' : 'personnel.desactive', 'Compte de '.$user->name.($user->actif ? ' réactivé' : ' désactivé'), null, null, ['user_id' => $user->id], $user->bloc_id);

        return back()->with('success', 'Compte '.($user->actif ? 'réactivé' : 'désactivé').'.');
    }

    /** Régénère code d'accès et mot de passe provisoire. */
    public function reinitialiser(User $user): RedirectResponse
    {
        abort_if($user->isPatient(), 404);
        $motDePasse = $this->codes->motDePasseProvisoire();
        $code = $this->codes->codeAccesPersonnel($user->roleEnum());
        $user->update(['password' => $motDePasse, 'code_unique_acces' => $code]);
        $this->journal->log('personnel.reinitialise', 'Accès de '.$user->name.' réinitialisés', null, null, ['user_id' => $user->id], $user->bloc_id);

        return back()->with([
            'success' => 'Accès réinitialisés pour '.$user->name.'.',
            'identifiants' => ['nom' => $user->name, 'email' => $user->email, 'code' => $code, 'password' => $motDePasse, 'role' => $user->roleLabel()],
        ]);
    }
}
