<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Contrôles appliqués à chaque requête d'un utilisateur connecté. */
class EnsureActive
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if (! $user->is_active) {
            return $this->signOut($request, 'Ce compte est désactivé.');
        }

        // Mot de passe changé ou accès réinitialisé : les sessions antérieures ne valent plus rien.
        if ((int) $request->session()->get('session_version', 0) !== (int) $user->session_version) {
            return $this->signOut($request, 'Votre session a été fermée. Reconnectez-vous.');
        }

        if ($user->must_change_password && ! $request->routeIs('password.*', 'logout')) {
            return redirect()->route('password.forced');
        }

        return $next($request);
    }

    private function signOut(Request $request, string $message)
    {
        // Sans Auth::logout() : il renouvellerait le jeton et toucherait aux autres appareils.
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['username' => $message]);
    }
}
