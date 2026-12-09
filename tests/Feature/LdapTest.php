<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\User;
use App\Support\Directory;
use App\Support\DirectoryUnavailable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LdapTest extends TestCase
{
    use RefreshDatabase;

    private object $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['ldap.enabled' => true]);

        $this->directory = new class extends Directory
        {
            /** identifiant => [nom, mot de passe] */
            public array $people = ['fatouma' => ['Fatouma Ali', 'Mot-Windows'], 'nouveau.agent' => ['Nouvel Agent', 'x']];

            public bool $down = false;

            public int $attempts = 0;

            public function authenticate(string $username, string $password): bool
            {
                $this->attempts++;

                return $this->find($username) !== null && $this->people[$username][1] === $password;
            }

            public function find(string $username): ?array
            {
                if ($this->down) {
                    throw new DirectoryUnavailable('panne');
                }

                return isset($this->people[$username])
                    ? ['dn' => '', 'username' => $username, 'name' => $this->people[$username][0], 'phone' => null]
                    : null;
            }

            public function search(string $term, int $limit = 8): array
            {
                return array_values(array_filter(array_map(fn (string $u) => $this->find($u), array_keys($this->people)),
                    fn (array $p) => str_contains(mb_strtolower($p['name']), mb_strtolower($term))));
            }
        };

        $this->app->instance(Directory::class, $this->directory);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function login(string $username, string $password)
    {
        return $this->post(route('login'), compact('username', 'password'));
    }

    public function test_users_sign_in_with_their_directory_password(): void
    {
        $this->user('fatouma')->forceFill(['password' => 'Ancien-mot-local-1', 'must_change_password' => true])->save();

        $this->login('fatouma', 'Ancien-mot-local-1')->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->login('DOMAINE\\fatouma', 'Mot-Windows')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user('fatouma'));
        $this->assertFalse($this->user('fatouma')->must_change_password);
        $this->get(route('profile.edit'))->assertOk()->assertSee('mot de passe Windows')->assertDontSee('Changer le mot de passe');
        $this->put(route('password.update'), [])->assertForbidden();
    }

    public function test_the_directory_is_only_asked_about_accounts_of_the_application(): void
    {
        $this->login('nouveau.agent', 'x')->assertSessionHasErrors('username');
        $this->user('fatouma')->update(['is_active' => false]);
        $this->login('fatouma', 'Mot-Windows')->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertSame(0, $this->directory->attempts);
    }

    public function test_the_administrator_keeps_a_local_password(): void
    {
        $this->directory->down = true;
        $this->user('admin')->forceFill(['password' => 'Secours-Admin-5812'])->save();

        $this->login('admin', 'Secours-Admin-5812')->assertRedirect(route('dashboard'));
        $this->assertSame(0, $this->directory->attempts);
    }

    public function test_an_unreachable_directory_is_reported_and_does_not_close_open_sessions(): void
    {
        $this->directory->down = true;

        $this->login('fatouma', 'Mot-Windows')->assertSessionHasErrors(['username' => 'L\'annuaire de l\'entreprise ne répond pas. Réessayez dans quelques instants.']);
        $this->actingAs($this->user('fatouma'))->get(route('dashboard'))->assertOk();
    }

    public function test_an_account_disabled_in_the_directory_is_signed_out(): void
    {
        $this->login('fatouma', 'Mot-Windows');
        $this->get(route('dashboard'))->assertOk();

        unset($this->directory->people['fatouma']);
        $this->get(route('dashboard'))->assertOk();

        $this->travel(16)->minutes();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_mfa_setup_is_confirmed_with_the_directory_password(): void
    {
        $this->actingAs($this->user('fatouma'));

        $this->post(route('mfa.start'), ['current_password' => 'faux'])->assertSessionHasErrors('current_password');
        $this->post(route('mfa.start'), ['current_password' => 'Mot-Windows'])->assertRedirect(route('mfa.setup'));
    }

    public function test_the_administrator_creates_accounts_from_the_directory(): void
    {
        $this->actingAs($this->user('admin'));
        $this->get(route('admin.users.create'))->assertOk()->assertSee('Chercher dans l\'annuaire', false);
        $this->getJson(route('admin.directory', ['q' => 'agent']))->assertJsonPath('people.0.username', 'nouveau.agent')
            ->assertJsonPath('people.0.taken', false)->assertJsonMissingPath('people.0.dn');

        $payload = ['name' => 'Nouvel Agent', 'role' => 'agent', 'unit' => 'section:'.Section::firstOrFail()->id, 'is_active' => '1'];

        $this->post(route('admin.users.store'), $payload + ['username' => 'faute.de.frappe'])->assertSessionHasErrors('username');
        $this->post(route('admin.users.store'), $payload + ['username' => 'nouveau.agent'])->assertSessionHasNoErrors();
        $this->assertFalse($this->user('nouveau.agent')->must_change_password);

        // Devenu administrateur, le compte quitte l'annuaire : un mot de passe local est exigé.
        $this->put(route('admin.users.update', $this->user('nouveau.agent')),
            ['name' => 'Nouvel Agent', 'username' => 'nouveau.agent', 'role' => 'admin', 'is_active' => '1'])
            ->assertSessionHasErrors('password');
    }

    public function test_ordinary_users_cannot_browse_the_directory(): void
    {
        $this->actingAs($this->user('fatouma'))->getJson(route('admin.directory', ['q' => 'agent']))->assertForbidden();
    }

    public function test_an_account_can_be_created_with_its_own_password_outside_the_directory(): void
    {
        $this->actingAs($this->user('admin'));
        $payload = ['name' => 'Prestataire Externe', 'role' => 'agent', 'unit' => 'section:'.Section::firstOrFail()->id, 'is_active' => '1',
            'username' => 'prestataire', 'directory_login' => '0'];

        // Hors annuaire : l'identifiant n'est pas cherché dans l'annuaire, mais un mot de passe est exigé.
        $this->post(route('admin.users.store'), $payload)->assertSessionHasErrors('password');
        $this->post(route('admin.users.store'), $payload + ['password' => 'Provisoire-Solide-4821'])->assertSessionHasNoErrors();

        $external = $this->user('prestataire');
        $this->assertFalse($external->usesDirectory());
        $this->assertTrue($external->must_change_password);

        auth()->logout();
        $this->directory->down = true;
        $this->login('prestataire', 'Provisoire-Solide-4821')->assertRedirect();
        $this->assertAuthenticatedAs($external);
        $this->assertSame(0, $this->directory->attempts);

        // Les autres comptes restent sur l'annuaire.
        auth()->logout();
        $this->directory->down = false;
        $this->login('fatouma', 'Mot-Windows')->assertRedirect(route('dashboard'));
    }
}
