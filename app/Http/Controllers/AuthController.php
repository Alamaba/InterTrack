<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\Directory;
use App\Support\DirectoryUnavailable;
use App\Support\StrongPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Échecs tolérés : par compte et adresse, puis tous comptes confondus pour une même adresse. */
    private const PER_ACCOUNT = 5;

    private const PER_ADDRESS = 25;

    private const ADDRESS_WINDOW = 600;

    public function create()
    {
        return view('auth.login');
    }

    public function store(Request $request, Directory $directory)
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        if (Directory::enabled()) {
            $credentials['username'] = Directory::shortName($credentials['username']);
        }

        $key = 'login:'.Str::lower($credentials['username']).'|'.$request->ip();
        $address = 'login-ip:'.$request->ip();

        foreach ([[$key, self::PER_ACCOUNT], [$address, self::PER_ADDRESS]] as [$limiter, $max]) {
            if (RateLimiter::tooManyAttempts($limiter, $max)) {
                throw ValidationException::withMessages([
                    'username' => 'Trop de tentatives. Réessayez dans '.RateLimiter::availableIn($limiter).' secondes.',
                ]);
            }
        }

        $user = User::where('username', $credentials['username'])->where('is_active', true)->first();

        // L'annuaire n'est sollicité que pour un compte InterTrack : la page ne sert pas à bloquer d'autres comptes.
        if ($user?->usesDirectory()) {
            try {
                $valid = $directory->authenticate($user->username, $credentials['password']);
            } catch (DirectoryUnavailable $e) {
                report($e);
                Audit::log('login_failed', 'Annuaire injoignable', name: $user->username);

                throw ValidationException::withMessages(['username' => 'L\'annuaire de l\'entreprise ne répond pas. Réessayez dans quelques instants.']);
            }
        } else {
            $valid = Auth::guard('web')->validate($credentials + ['is_active' => true]);
        }

        if (! $valid) {
            RateLimiter::hit($key);
            RateLimiter::hit($address, self::ADDRESS_WINDOW);
            Audit::log('login_failed', null, name: $credentials['username']);

            throw ValidationException::withMessages(['username' => 'Identifiant ou mot de passe incorrect.']);
        }

        RateLimiter::clear($key);

        // Un ancien mot de passe trop faible doit être remplacé. Celui de l'annuaire se gère sous Windows.
        $weak = ! $user->usesDirectory() && Validator::make(
            ['password' => $credentials['password']],
            ['password' => StrongPassword::rules($user->username, $user->name)],
        )->fails();

        if ($user->usesDirectory() && $user->must_change_password) {
            $user->forceFill(['must_change_password' => false])->save();
        }

        if ($weak && ! $user->must_change_password) {
            $user->forceFill(['must_change_password' => true])->save();
        }

        if ($user->hasMfa()) {
            // Pas encore connecté : le code de l'application est exigé.
            $request->session()->regenerate();
            $request->session()->put('mfa_pending', [
                'user' => $user->id,
                'remember' => $request->boolean('remember'),
                'version' => $user->session_version,
                'expires' => now()->addMinutes(5)->timestamp,
            ]);

            return redirect()->route('mfa.challenge');
        }

        return self::signIn($request, $user, $request->boolean('remember'));
    }

    public static function signIn(Request $request, User $user, bool $remember)
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put('session_version', (int) $user->session_version);
        $request->session()->put('directory_checked_at', now()->timestamp);
        Audit::log('login', $user->hasMfa() ? 'Avec double authentification' : null, $user);

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request)
    {
        // L'appareil ne doit plus recevoir les alertes du compte qui se déconnecte.
        if (is_string($endpoint = $request->input('push_endpoint')) && $endpoint !== '') {
            $request->user()?->deletePushSubscription($endpoint);
        }

        Audit::log('logout');
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
