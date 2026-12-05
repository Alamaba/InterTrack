<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\Mfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Deuxième étape de la connexion : le code de l'application ou un code de secours. */
class MfaChallengeController extends Controller
{
    public function create(Request $request)
    {
        return $this->pendingUser($request) ? view('auth.challenge') : redirect()->route('login');
    }

    public function store(Request $request)
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        $user = $this->pendingUser($request);

        if (! $user) {
            return redirect()->route('login')->withErrors(['username' => 'La vérification a expiré. Reconnectez-vous.']);
        }

        $key = 'mfa:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Trop de tentatives. Réessayez dans '.RateLimiter::availableIn($key).' secondes.']);
        }

        $method = Mfa::consume($user, $code);

        if (! $method) {
            RateLimiter::hit($key, 300);
            Audit::log('mfa_failed', null, $user);

            throw ValidationException::withMessages(['code' => 'Code incorrect ou déjà utilisé.']);
        }

        RateLimiter::clear($key);
        $remember = (bool) $request->session()->pull('mfa_pending')['remember'];

        if ($method === 'recovery') {
            Audit::log('mfa_recovery_used', null, $user);
            $request->session()->flash('error', 'Code de secours utilisé. Il en reste '.count($user->fresh()->mfa_recovery_codes ?? []).'.');
        }

        return AuthController::signIn($request, $user->fresh(), $remember);
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('mfa_pending');

        if (! $pending || $pending['expires'] < now()->timestamp) {
            return null;
        }

        $user = User::find($pending['user']);

        return $user && $user->is_active && $user->hasMfa() && (int) $user->session_version === (int) $pending['version'] ? $user : null;
    }
}
