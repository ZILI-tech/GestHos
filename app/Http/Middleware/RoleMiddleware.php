<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restreint une route à un ou plusieurs rôles : ->middleware('role:medecin,superadmin').
 * Le Super Admin dispose d'un accès de supervision sur tous les espaces du personnel.
 */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->actif) {
            auth()->logout();

            return redirect()->route('login')->withErrors(['email' => 'Ce compte a été désactivé. Contactez la direction.']);
        }

        $autorises = array_filter(array_map(fn ($r) => Role::fromLoose($r), $roles));
        $mine = $user->roleEnum();

        // Super Admin : supervision globale de tous les espaces professionnels
        if ($mine === Role::SuperAdmin && ! in_array(Role::Patient, $autorises, true)) {
            return $next($request);
        }

        if ($mine && in_array($mine, $autorises, true)) {
            return $next($request);
        }

        abort(403, "Accès réservé : cet espace n'est pas accessible avec votre rôle (".$user->roleLabel().').');
    }
}
