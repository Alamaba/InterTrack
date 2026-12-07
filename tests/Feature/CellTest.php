<?php

namespace Tests\Feature;

use App\Models\Departure;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cellule : équipe rattachée directement au département, dirigée par un responsable. */
class CellTest extends TestCase
{
    use RefreshDatabase;

    private Service $cell;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $department = $this->user('chef.dep')->department;

        // Tout passe par les écrans de l'administrateur.
        $this->actingAs($this->user('admin'))
            ->post(route('admin.structure.store', 'cellules'), ['name' => 'Cellule Qualité', 'department_id' => $department->id])
            ->assertSessionHasNoErrors();
        $this->cell = Service::where('is_cell', true)->firstOrFail();

        $account = ['password' => 'Provisoire-8274', 'is_active' => '1'];
        $this->post(route('admin.users.store'), ['name' => 'Rachid Omar', 'username' => 'resp', 'role' => 'responsable', 'cell_id' => $this->cell->id] + $account)
            ->assertSessionHasNoErrors();
        // Le formulaire envoie aussi la liste « section », masquée : seul « unit » compte pour un agent.
        $this->post(route('admin.users.store'), ['name' => 'Nima Abdi', 'username' => 'nima', 'role' => 'agent', 'unit' => 'cell:'.$this->cell->id, 'section_id' => $this->user('ali')->section_id] + $account)
            ->assertSessionHasNoErrors();

        User::whereIn('username', ['resp', 'nima'])->update(['must_change_password' => false]);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function leave(string $username, string $type, string $reason): Departure
    {
        $this->actingAs($this->user($username))->post(route('departures.store'), [
            'type' => $type, 'destination' => 'Mairie', 'reason' => $reason,
            'expected_return_at' => now()->addHour()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();

        return $this->user($username)->openDeparture()->firstOrFail();
    }

    public function test_accounts_are_attached_to_the_cell(): void
    {
        foreach (['resp', 'nima'] as $name) {
            $user = $this->user($name);
            $this->assertSame($this->cell->id, $user->service_id);
            $this->assertSame($this->cell->department_id, $user->department_id);
            $this->assertNull($user->section_id);
        }

        $this->actingAs($this->user('admin'));
        $account = ['name' => 'Autre', 'password' => 'Provisoire-8274', 'is_active' => '1'];

        // Un seul responsable par cellule.
        $this->post(route('admin.users.store'), ['username' => 'doublon', 'role' => 'responsable', 'cell_id' => $this->cell->id] + $account)
            ->assertSessionHasErrors('role');
        // Une cellule n'a ni chef de service ni section.
        $this->post(route('admin.users.store'), ['username' => 'chefc', 'role' => 'chef_service', 'service_id' => $this->cell->id] + $account)
            ->assertSessionHasErrors('service_id');
        $this->post(route('admin.structure.store', 'sections'), ['name' => 'Interdite', 'service_id' => $this->cell->id])
            ->assertSessionHasErrors('service_id');
        $this->get(route('admin.structure.edit', ['services', $this->cell->id]))->assertNotFound();
        $this->delete(route('admin.structure.destroy', ['cellules', $this->cell->id]))->assertSessionHas('error');

        foreach (['departements', 'services', 'sections', 'cellules'] as $kind) {
            $this->get(route('admin.structure.index', $kind))->assertOk();
        }
        $this->get(route('admin.overview'))->assertOk()->assertSee('Cellule Qualité')->assertSee('Rachid Omar');
        $this->get(route('admin.users.edit', $this->user('nima')))->assertOk();
    }

    public function test_responsable_validates_the_agents_of_the_cell(): void
    {
        $departure = $this->leave('nima', 'personnel', 'Motif de Nima');
        $this->assertNull($departure->section_id);
        $this->assertSame(1, $this->user('resp')->notifications()->count());

        // Les chefs d'un service n'agissent pas sur cet agent.
        foreach (['chef.info', 'chef.reseau'] as $name) {
            $this->actingAs($this->user($name))->post(route('validations.approve', $departure))->assertForbidden();
        }

        $this->actingAs($this->user('resp'))->get(route('validations.index'))->assertSee('Motif de Nima');
        $this->get(route('dashboard'))->assertOk()->assertSee('Cellule Qualité')->assertDontSee('Ali Moussa');
        $this->post(route('validations.approve', $departure))->assertSessionHas('success');
        $this->assertSame('en_cours', $departure->fresh()->status->value);

        $this->get(route('statistics'))->assertOk()->assertViewHas('count', 1)->assertSee('Cellule Qualité')->assertDontSee('Par section');
        $this->get(route('departures.index'))->assertOk()->assertSee('Nima Abdi');
        $this->actingAs($this->user('chef.info'))->get(route('departures.index'))->assertDontSee('Nima Abdi');
    }

    public function test_department_chief_stands_in_for_the_responsable(): void
    {
        $departure = $this->leave('nima', 'personnel', 'Motif de Nima');
        $this->assertSame(1, $this->user('chef.dep')->notifications()->count());

        $this->actingAs($this->user('chef.dep'))->get(route('validations.index'))->assertSee('Motif de Nima');
        $this->post(route('validations.approve', $departure))->assertSessionHas('success');
        $this->assertSame('en_cours', $departure->fresh()->status->value);
    }

    public function test_department_chief_validates_the_responsable(): void
    {
        $departure = $this->leave('resp', 'personnel', 'Motif du responsable');
        $this->assertSame(1, $this->user('chef.dep')->notifications()->count());

        // L'agent de la cellule ne voit pas la demande en attente.
        $this->actingAs($this->user('nima'))->get(route('departures.index'))->assertDontSee('Motif du responsable');
        $this->post(route('validations.approve', $departure))->assertForbidden();
        $this->actingAs($this->user('resp'))->post(route('validations.approve', $departure))->assertForbidden();

        $this->actingAs($this->user('chef.dep'))->get(route('dashboard'))->assertSee('Motif du responsable')->assertSee('Validations');
        $this->get(route('validations.index'))->assertSee('Motif du responsable')->assertDontSee('Rendez-vous médical');
        $this->post(route('validations.approve', $departure))->assertSessionHas('success');
        $this->assertSame('en_cours', $departure->fresh()->status->value);

        // Une sortie d'agent reste hors de sa portée.
        $other = $this->user('hodan')->openDeparture()->firstOrFail();
        $this->post(route('validations.approve', $other))->assertForbidden();

        $this->post(route('departures.mark-returned', $departure), ['minutes_ago' => 0])->assertSessionHas('success');
        $this->assertSame('termine', $departure->fresh()->status->value);
    }

    public function test_department_figures_include_the_cell(): void
    {
        $this->leave('nima', 'professionnel', 'Contrôle');
        $this->assertSame(0, $this->user('chef.dep')->notifications()->count());
        $this->leave('resp', 'professionnel', 'Audit');
        $this->assertSame(1, $this->user('chef.dep')->notifications()->count());

        $this->actingAs($this->user('chef.dep'));
        $overview = $this->get(route('statistics'))->assertSee('Par service et cellule')->assertSee('1 service(s) · 1 cellule(s)')
            ->assertViewHas('count', 4);
        $this->assertCount(2, $overview->viewData('comparison'));
        $this->get(route('statistics', ['service' => $this->cell->id]))->assertViewHas('count', 2)->assertDontSee('Par section');
        $this->get(route('departures.index', ['service' => $this->cell->id]))->assertSee('Nima Abdi')->assertDontSee('Ali Moussa');
        $this->get(route('dashboard'))->assertSee('Rachid Omar')->assertSee('Ali Moussa');
    }

    public function test_department_without_cell_has_nothing_to_validate(): void
    {
        User::whereIn('username', ['resp', 'nima'])->delete();
        $this->cell->delete();

        $this->actingAs($this->user('chef.dep'))->get(route('dashboard'))->assertOk()->assertDontSee('Validations');
    }
}
