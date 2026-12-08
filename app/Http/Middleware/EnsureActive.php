<?php

namespace App\Http\Middleware;

use App\Support\Directory;
use App\Support\DirectoryUnavailable;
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

        if ($user->usesDirectory() && ! $this->stillInDirectory($request, $user->username)) {
            return $this->signOut($request, 'Ce compte n\'est plus actif dans l\'annuaire.');
        }

        if ($user->must_change_password && ! $user->usesDirectory() && ! $request->routeIs('password.*', 'logout')) {
            return redirect()->route('password.forced');
        }

        return $next($request);
    }

    /** Revérifié tous les quarts d'heure : un compte désactivé sous Windows perd aussi InterTrack. */
    private function stillInDirectory(Request $request, string $username): bool
    {
        if ($request->session()->get('directory_checked_at', 0) > now()->subMinutes(15)->timestamp) {
            return true;
        }

        try {
            $found = app(Directory::class)->find($username) !== null;
        } catch (DirectoryUnavailable $e) {
            // Annuaire en panne : les personnes déjà connectées continuent de travailler.
            report($e);
            $found = true;
        }

        $request->session()->put('directory_checked_at', now()->timestamp);

        return $found;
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
