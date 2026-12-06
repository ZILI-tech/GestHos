<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function __construct(protected JournalService $journal) {}

    /** Portail grand public (patients). */
    public function create(): View
    {
        return view('auth.login');
    }

    /** Portail intranet hôpital (personnel). */
    public function createHopital(): View
    {
        return view('auth.hopital-login');
    }

    /** Connexion patient : e-mail + mot de passe. */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        $user = $request->user();

        // Le personnel doit passer par le portail intranet (code unique d'accès obligatoire).
        if ($user->isStaff()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('hopital.login')->withErrors([
                'email' => 'Compte professionnel détecté : connectez-vous via le portail intranet avec votre code unique d\'accès.',
            ])->withInput(['email' => $user->email]);
        }

        $this->marquerConnexion($user);

        return redirect()->intended(route($user->dashboardRoute()));
    }

    /** Connexion personnel : e-mail + code unique d'accès + mot de passe. */
    public function storeHopital(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code_unique_acces' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string'],
        ]);

        $key = 'hopital-login|'.Str::lower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['email' => 'Trop de tentatives. Réessayez dans '.RateLimiter::availableIn($key).' secondes.'])->onlyInput('email');
        }

        $user = User::where('email', Str::lower($data['email']))
            ->where('code_unique_acces', Str::upper(trim($data['code_unique_acces'])))
            ->first();

        if (! $user || ! $user->isStaff() || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['email' => 'Identifiants, code unique d\'accès ou mot de passe invalides.'])->onlyInput('email');
        }

        if (! $user->actif) {
            return back()->withErrors(['email' => 'Ce compte a été désactivé par la direction.'])->onlyInput('email');
        }

        RateLimiter::clear($key);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $this->marquerConnexion($user);

        return redirect()->intended(route($user->dashboardRoute()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $etaitStaff = $user?->isStaff();

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($etaitStaff ? route('hopital.login') : '/');
    }

    protected function marquerConnexion(User $user): void
    {
        $user->forceFill(['derniere_connexion_at' => now()])->save();
        if ($user->roleEnum() !== Role::Patient) {
            $this->journal->log('auth.connexion', $user->name.' ('.$user->roleLabel().') s\'est connecté', null, $user, [], $user->bloc_id);
        }
    }
}
