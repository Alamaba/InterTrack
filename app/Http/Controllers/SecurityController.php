<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\Mfa;
use App\Support\QrSvg;
use App\Support\StrongPassword;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Mot de passe et double authentification de l'utilisateur connecté. */
class SecurityController extends Controller
{
    public function forced(Request $request)
    {
        return $request->user()->must_change_password ? view('auth.password') : redirect()->route('dashboard');
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', ...StrongPassword::rules($user->username, $user->name)],
        ]);

        $wasForced = $user->must_change_password;
        $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        $this->closeOtherSessions($request);
        Audit::log('password_changed');

        return redirect()->route($wasForced ? 'dashboard' : 'profile.edit')
            ->with('success', 'Mot de passe mis à jour. Vos autres sessions ont été fermées.');
    }

    /** Étape 1 : un nouveau secret est préparé et affiché en QR code. */
    public function start(Request $request)
    {
        $this->confirmPassword($request);
        abort_if($request->user()->hasMfa(), 409, 'La double authentification est déjà active.');

        $request->session()->put('mfa_setup', encrypt(Mfa::secret()));

        return redirect()->route('mfa.setup');
    }

    public function setup(Request $request)
    {
        if (! $request->session()->has('mfa_setup') || $request->user()->hasMfa()) {
            return redirect()->route('profile.edit');
        }

        $secret = decrypt($request->session()->get('mfa_setup'));

        return response()->view('auth.mfa-setup', [
            'qr' => 'data:image/svg+xml;base64,'.base64_encode(QrSvg::render(Mfa::uri($request->user(), $secret))),
            'secret' => $secret,
        ])->header('Cache-Control', 'no-store, private');
    }

    /** Étape 2 : l'activation n'a lieu qu'après un premier code correct. */
    public function enable(Request $request)
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        abort_unless($request->session()->has('mfa_setup'), 409, 'La configuration a expiré. Recommencez depuis votre profil.');

        $secret = decrypt($request->session()->get('mfa_setup'));
        $step = Mfa::matchingStep($secret, $code);

        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'Code incorrect. Vérifiez l\'heure de votre téléphone et saisissez le code affiché.']);
        }

        [$plain, $hashes] = Mfa::recoveryCodes();
        $request->user()->forceFill([
            'mfa_secret' => $secret, 'mfa_recovery_codes' => $hashes, 'mfa_enabled_at' => now(), 'mfa_last_step' => $step,
        ])->save();

        $request->session()->forget('mfa_setup');
        $this->closeOtherSessions($request);
        Audit::log('mfa_enabled');

        return redirect()->route('profile.edit')->with('success', 'Double authentification activée.')->with('recovery', $plain);
    }

    public function disable(Request $request)
    {
        $this->confirmPassword($request);
        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];

        if (! Mfa::consume($request->user(), $code)) {
            throw ValidationException::withMessages(['code' => 'Code incorrect ou déjà utilisé.']);
        }

        $request->user()->refresh()->disableMfa();
        $this->closeOtherSessions($request);
        Audit::log('mfa_disabled');

        return redirect()->route('profile.edit')->with('success', 'Double authentification désactivée.');
    }

    public function renewCodes(Request $request)
    {
        $this->confirmPassword($request);
        abort_unless($request->user()->hasMfa(), 409, 'La double authentification n\'est pas active.');

        [$plain, $hashes] = Mfa::recoveryCodes();
        $request->user()->forceFill(['mfa_recovery_codes' => $hashes])->save();
        Audit::log('mfa_codes');

        return redirect()->route('profile.edit')->with('success', 'Nouveaux codes de secours générés.')->with('recovery', $plain);
    }

    private function confirmPassword(Request $request): void
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
    }

    private function closeOtherSessions(Request $request): void
    {
        $request->user()->revokeSessions();
        $request->session()->regenerate();
        $request->session()->put('session_version', (int) $request->user()->session_version);
    }
}
