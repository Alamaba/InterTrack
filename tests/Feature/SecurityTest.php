<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Mfa;
use App\Support\QrSvg;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG = 'Provisoire-8274';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function withPassword(string $username, string $password = self::STRONG): User
    {
        $user = $this->user($username);
        $user->forceFill(['password' => $password])->save();

        return $user;
    }

    private function login(string $username, string $password = self::STRONG)
    {
        return $this->post(route('login'), compact('username', 'password'));
    }

    private function code(string $secret, int $offset = 0): string
    {
        $totp = new Google2FA;

        return $totp->oathTotp($secret, $totp->getTimestamp() + $offset);
    }

    private function enableMfa(User $user): array
    {
        $secret = Mfa::secret();
        [$plain, $hashes] = Mfa::recoveryCodes();
        $user->forceFill(['mfa_secret' => $secret, 'mfa_recovery_codes' => $hashes, 'mfa_enabled_at' => now()])->save();

        return [$secret, $plain];
    }

    public function test_a_weak_password_must_be_replaced_before_anything_else(): void
    {
        $this->login('ali', 'demo12345')->assertRedirect(route('dashboard'));
        $this->get('/')->assertRedirect(route('password.forced'));
        $this->get(route('departures.index'))->assertRedirect(route('password.forced'));
        $this->get(route('password.forced'))->assertOk()->assertSee('Nouveau mot de passe');

        foreach (['demo12345', 'court1', 'motdepasse2026', 'aaaaaaaaaaaa1', 'AliMoussa2026', 'sanschiffres'] as $weak) {
            $this->put(route('password.update'), ['current_password' => 'demo12345', 'password' => $weak, 'password_confirmation' => $weak])
                ->assertSessionHasErrors('password');
        }

        $this->put(route('password.update'), ['current_password' => 'demo12345', 'password' => self::STRONG, 'password_confirmation' => self::STRONG])
            ->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
        $this->get('/')->assertOk();
        $this->assertTrue(Hash::check(self::STRONG, $this->user('ali')->password));
    }

    public function test_changing_or_resetting_a_password_closes_other_sessions(): void
    {
        $this->withPassword('ali');
        $this->login('ali');
        $this->get('/')->assertOk();

        // Une autre session change le mot de passe : celle-ci ne vaut plus rien.
        $this->user('ali')->revokeSessions();
        Auth::forgetGuards();
        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();

        // L'administrateur attribue un mot de passe : sessions fermées et changement imposé.
        $ali = $this->user('ali');
        $this->actingAs($this->user('admin'))->put(route('admin.users.update', $ali), [
            'name' => $ali->name, 'username' => $ali->username, 'role' => 'agent', 'section_id' => $ali->section_id,
            'is_active' => '1', 'password' => 'Nouveau-Code-55',
        ])->assertSessionHasNoErrors();

        $this->assertTrue($this->user('ali')->must_change_password);
        $this->assertSame($ali->session_version + 1, $this->user('ali')->session_version);
    }

    public function test_one_address_cannot_try_every_account(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->login("inconnu{$i}", 'Mauvais-000')->assertSessionHasErrors('username');
        }

        $this->withPassword('ali');
        $this->login('ali')->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertSame(25, AuditLog::where('action', 'login_failed')->count());
    }

    public function test_user_enables_mfa_with_a_qr_code(): void
    {
        $this->withPassword('ali');
        $this->login('ali');

        $this->post(route('mfa.start'), ['current_password' => 'faux'])->assertSessionHasErrors('current_password');
        $this->post(route('mfa.start'), ['current_password' => self::STRONG])->assertRedirect(route('mfa.setup'));
        $page = $this->get(route('mfa.setup'))->assertOk()->assertSee('data:image/svg+xml;base64', false)->assertHeader('Cache-Control');
        $secret = $page->viewData('secret');

        $this->put(route('mfa.enable'), ['code' => '000000' === $this->code($secret) ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($this->user('ali')->hasMfa());

        $this->put(route('mfa.enable'), ['code' => $this->code($secret)])->assertSessionHasNoErrors()->assertSessionHas('recovery');
        $ali = $this->user('ali');
        $this->assertTrue($ali->hasMfa());
        $this->assertStringNotContainsString($secret, $ali->getRawOriginal('mfa_secret'));
        $this->assertArrayNotHasKey('mfa_secret', $ali->toArray());
        $this->get('/')->assertOk();
    }

    public function test_login_requires_the_code_and_refuses_reuse(): void
    {
        [$secret, $recovery] = $this->enableMfa($this->withPassword('ali'));

        $this->login('ali')->assertRedirect(route('mfa.challenge'));
        $this->assertGuest();
        $this->get('/')->assertRedirect(route('login'));

        $code = $this->code($secret);
        $this->post(route('mfa.challenge'), ['code' => $code])->assertRedirect();
        $this->assertAuthenticatedAs($this->user('ali'));

        $this->post(route('logout'));
        $this->login('ali');
        $this->post(route('mfa.challenge'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();

        // Un code de secours fonctionne une seule fois.
        $this->post(route('mfa.challenge'), ['code' => strtoupper($recovery[0])])->assertRedirect();
        $this->assertAuthenticated();
        $this->post(route('logout'));
        $this->login('ali');
        $this->post(route('mfa.challenge'), ['code' => $recovery[0]])->assertSessionHasErrors('code');
    }

    public function test_code_guessing_is_limited_and_the_challenge_expires(): void
    {
        [$secret] = $this->enableMfa($this->withPassword('ali'));
        $this->login('ali');

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('mfa.challenge'), ['code' => 'faux-faux0']);
        }

        $this->post(route('mfa.challenge'), ['code' => $this->code($secret)])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->travel(6)->minutes();
        $this->post(route('mfa.challenge'), ['code' => $this->code($secret)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_only_the_admin_can_reset_someone_mfa(): void
    {
        $ali = $this->withPassword('ali');
        $this->enableMfa($ali);

        $this->actingAs($this->user('chef.info'))->delete(route('admin.users.reset-mfa', $ali))->assertForbidden();
        $this->actingAs($this->user('admin'))->get(route('admin.users.edit', $ali))->assertSee('Réinitialiser le MFA');
        $this->delete(route('admin.users.reset-mfa', $ali))->assertSessionHas('success');

        $fresh = $this->user('ali');
        $this->assertFalse($fresh->hasMfa());
        $this->assertNull($fresh->mfa_secret);
        $this->assertSame($ali->session_version + 1, $fresh->session_version);
        $this->assertSame(1, $fresh->notifications()->count());
        $this->assertSame(1, AuditLog::where('action', 'mfa_reset')->count());

        $this->get(route('admin.journal'))->assertOk()->assertSee('Double authentification réinitialisée');
        $this->actingAs($this->user('chef.dep'))->get(route('admin.journal'))->assertForbidden();
    }

    public function test_command_line_reset_for_a_locked_out_admin(): void
    {
        $this->enableMfa($this->user('admin'));
        $this->artisan('mfa:reset', ['username' => 'admin'])->assertSuccessful();
        $this->assertFalse($this->user('admin')->hasMfa());
    }

    public function test_journal_never_stores_secrets_and_headers_are_set(): void
    {
        $this->login('ali', 'Secret-Tape-123');
        $this->assertStringNotContainsString('Secret-Tape-123', AuditLog::all()->toJson());

        $response = $this->get(route('login'))->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Referrer-Policy', 'same-origin');
        $this->assertStringContainsString("script-src 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)/', $response->getContent());
        $this->assertStringStartsWith('<svg', QrSvg::render('otpauth://totp/test?secret=ABC'));
    }
}
