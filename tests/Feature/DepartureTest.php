<?php

namespace Tests\Feature;

use App\Enums\DepartureStatus;
use App\Models\Departure;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function payload(array $override = []): array
    {
        return $override + [
            'type' => 'professionnel', 'destination' => 'Mairie', 'reason' => 'Dépannage',
            'expected_return_at' => now()->addHour()->format('Y-m-d\TH:i'),
        ];
    }

    public function test_guests_are_redirected_and_login_works(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk();
        $this->post(route('login'), ['username' => 'ali', 'password' => 'demo12345'])->assertRedirect(route('dashboard'));
    }

    public function test_every_page_renders_for_its_role(): void
    {
        foreach (['chef.dep', 'chef.info', 'chef.reseau', 'ali', 'fatouma', 'hodan'] as $name) {
            $this->actingAs($this->user($name))->get('/')->assertOk();
            $this->get(route('departures.index'))->assertOk();
            $this->get(route('profile.edit'))->assertOk();
        }

        $this->actingAs($this->user('fatouma'))->get(route('departures.create'))->assertOk();
        $this->actingAs($this->user('chef.info'))->get(route('validations.index'))->assertOk()->assertSee('Rendez-vous médical');

        $this->actingAs($this->user('admin'))->get('/')->assertRedirect(route('admin.overview'));
        $this->get(route('admin.overview'))->assertOk();
        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('admin.users.create'))->assertOk();
        $this->get(route('admin.users.edit', $this->user('ali')))->assertOk();

        foreach (['departements' => 'departments', 'services' => 'services', 'sections' => 'sections'] as $kind => $table) {
            $this->get(route('admin.structure.index', $kind))->assertOk();
            // Le premier identifiant n'est pas toujours 1 (SQL Server ne remet pas ses compteurs à zéro).
            $this->get(route('admin.structure.edit', [$kind, \Illuminate\Support\Facades\DB::table($table)->min('id')]))->assertOk();
        }
    }

    public function test_professional_departure_is_immediate_and_return_closes_it(): void
    {
        $agent = $this->user('fatouma');
        $this->actingAs($agent)->post(route('departures.store'), $this->payload())->assertSessionHasNoErrors();
        $departure = $agent->openDeparture()->first();
        $this->assertSame(DepartureStatus::EnCours, $departure->status);

        $this->post(route('departures.store'), $this->payload());
        $this->assertSame(1, $agent->departures()->count());

        $this->post(route('departures.return', $departure))->assertRedirect();
        $this->assertSame(DepartureStatus::Termine, $departure->fresh()->status);
    }

    public function test_personal_departure_needs_the_right_chief(): void
    {
        $departure = $this->user('hodan')->openDeparture()->first();
        $this->assertSame(DepartureStatus::EnAttente, $departure->status);

        // Autre section, collègue et chef de département : pas le droit de valider.
        foreach (['chef.reseau', 'idris', 'chef.dep'] as $name) {
            $this->actingAs($this->user($name))->post(route('validations.approve', $departure))->assertForbidden();
        }

        $this->actingAs($this->user('chef.support'))->post(route('validations.approve', $departure))->assertRedirect();
        $this->assertSame(DepartureStatus::EnCours, $departure->fresh()->status);
    }

    public function test_section_chief_is_validated_by_service_chief_only(): void
    {
        $chief = $this->user('chef.reseau');
        $this->actingAs($chief)->post(route('departures.store'), $this->payload(['type' => 'personnel']));
        $departure = $chief->openDeparture()->first();

        $this->post(route('validations.approve', $departure))->assertForbidden();
        $this->actingAs($this->user('chef.info'))->post(route('validations.refuse', $departure), ['refusal_reason' => 'Réunion'])->assertRedirect();
        $this->assertSame(DepartureStatus::Refuse, $departure->fresh()->status);
    }

    public function test_personal_reason_is_hidden_from_colleagues(): void
    {
        $departure = $this->user('hodan')->openDeparture()->first();

        // En attente : invisible pour un collègue.
        $this->actingAs($this->user('idris'))->get(route('departures.index'))->assertDontSee('Rendez-vous médical');
        $this->assertFalse(Departure::visibleTo($this->user('ali'))->whereKey($departure->id)->exists());

        $this->actingAs($this->user('chef.support'))->post(route('validations.approve', $departure));

        foreach (['idris', 'ali', 'chef.reseau'] as $name) {
            $this->actingAs($this->user($name))->get('/')->assertSee('Hodan Said')->assertDontSee('Rendez-vous médical');
            $this->get(route('departures.index'))->assertSee('Hodan Said')->assertDontSee('Rendez-vous médical');
        }

        foreach (['hodan', 'chef.support', 'chef.info', 'chef.dep'] as $name) {
            $this->actingAs($this->user($name))->get(route('departures.index'))->assertSee('Rendez-vous médical');
        }
    }

    public function test_other_services_see_nothing_and_chiefs_cannot_declare(): void
    {
        $department = $this->user('ali')->department;
        $service = $department->services()->create(['name' => 'Service RH']);
        $section = $service->sections()->create(['name' => 'Paie']);
        $outsider = User::factory()->create(['department_id' => $department->id, 'service_id' => $service->id, 'section_id' => $section->id]);

        $this->actingAs($outsider)->get('/')->assertDontSee('Ali Moussa');
        $this->get(route('departures.index'))->assertDontSee('Ali Moussa');

        foreach (['chef.info', 'chef.dep', 'admin'] as $name) {
            $this->actingAs($this->user($name))->post(route('departures.store'), $this->payload())->assertForbidden();
        }

        $this->actingAs($this->user('ali'))->get(route('admin.overview'))->assertForbidden();
    }

    public function test_admin_builds_the_structure_and_accounts(): void
    {
        $this->actingAs($this->user('admin'));
        $this->post(route('admin.structure.store', 'departements'), ['name' => 'Finances'])->assertSessionHasNoErrors();
        $department = \App\Models\Department::where('name', 'Finances')->firstOrFail();
        $this->post(route('admin.structure.store', 'services'), ['name' => 'Budget', 'department_id' => $department->id])->assertSessionHasNoErrors();
        $service = $department->services()->firstOrFail();
        $this->post(route('admin.structure.store', 'sections'), ['name' => 'Suivi', 'service_id' => $service->id])->assertSessionHasNoErrors();
        $section = $service->sections()->firstOrFail();

        $account = ['name' => 'Nouvel Agent', 'username' => 'nouveau', 'role' => 'agent', 'section_id' => $section->id, 'password' => 'Provisoire-8274', 'is_active' => '1'];
        $this->post(route('admin.users.store'), $account)->assertSessionHasNoErrors();
        $this->assertSame($department->id, $this->user('nouveau')->department_id);

        // Un seul chef par poste.
        $taken = $this->user('chef.reseau')->section_id;
        $this->post(route('admin.users.store'), ['username' => 'doublon', 'role' => 'chef_section', 'section_id' => $taken] + $account)
            ->assertSessionHasErrors('role');

        // Suppression refusée tant que des éléments sont rattachés.
        $this->delete(route('admin.structure.destroy', ['departements', $department->id]));
        $this->assertModelExists($department);
    }

    public function test_deactivation_closes_the_open_departure_and_blocks_access(): void
    {
        $ali = $this->user('ali');
        $departure = $ali->openDeparture()->first();

        $this->actingAs($this->user('admin'))->put(route('admin.users.update', $ali), [
            'name' => $ali->name, 'username' => $ali->username, 'role' => 'agent', 'section_id' => $ali->section_id,
        ])->assertSessionHasNoErrors();

        $this->assertSame(DepartureStatus::Termine, $departure->fresh()->status);
        $this->actingAs($ali->fresh())->get('/')->assertRedirect(route('login'));
    }
}
