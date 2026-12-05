<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatisticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(15, 0));
        $this->seed(DemoSeeder::class);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    public function test_only_chiefs_can_open_statistics(): void
    {
        foreach (['chef.dep', 'chef.info', 'chef.reseau'] as $name) {
            foreach ([7, 30, 90] as $days) {
                $this->actingAs($this->user($name))->get(route('statistics', ['days' => $days]))->assertOk();
            }
        }

        foreach (['ali', 'admin'] as $name) {
            $this->actingAs($this->user($name))->get(route('statistics'))->assertForbidden();
        }
    }

    public function test_figures_follow_the_chief_perimeter(): void
    {
        $this->actingAs($this->user('chef.info'))->get(route('statistics'))
            ->assertViewHas('count', 2)->assertSee('Ali Moussa')->assertSee('Idris Aden')
            ->assertDontSee('Rendez-vous médical');

        $this->actingAs($this->user('chef.reseau'))->get(route('statistics'))
            ->assertViewHas('count', 1)->assertSee('Ali Moussa')->assertDontSee('Idris Aden');

        // Un chef de section ne peut pas demander une autre section.
        $this->get(route('statistics', ['section' => $this->user('idris')->section_id]))->assertSessionHasErrors('section');
    }

    public function test_late_returns_and_durations_are_computed(): void
    {
        $departure = $this->user('idris')->openDeparture()->first();
        $departure->update(['status' => 'termine', 'returned_at' => now()]);

        $this->actingAs($this->user('chef.support'))->get(route('statistics'))
            ->assertViewHas('finished', 1)->assertViewHas('late', 1)->assertViewHas('totalTime', '1 h 00'); // 12h-14h : pause non comptée
    }

    public function test_department_chief_browses_by_service_then_section(): void
    {
        $department = $this->user('chef.dep')->department;
        $info = $this->user('chef.info')->service;

        // Aucune limite sur le nombre de services d'un département.
        foreach (['Service RH', 'Service Finances', 'Service Logistique', 'Service Juridique'] as $name) {
            $department->services()->create(['name' => $name])->sections()->create(['name' => 'Section de '.$name]);
        }

        $this->actingAs($this->user('chef.dep'));

        $overview = $this->get(route('statistics'))->assertOk()->assertSee('Par service')->assertSee('5 service(s)')
            ->assertDontSee('Section Réseaux');
        $this->assertCount(5, $overview->viewData('comparison'));
        $this->assertSame(2, $overview->viewData('count'));

        $this->get(route('statistics', ['service' => $info->id]))->assertSee('Par section')
            ->assertSee('Section Réseaux')->assertSee('Section Support')->assertDontSee('Section de Service RH')
            ->assertViewHas('count', 2);

        $rh = $department->services()->where('name', 'Service RH')->first();
        $this->get(route('statistics', ['service' => $rh->id]))->assertViewHas('count', 0);
        $this->get(route('statistics', ['service' => $rh->id, 'section' => $this->user('ali')->section_id]))->assertSessionHasErrors('section');

        $this->get(route('departures.index'))->assertSee('Tout le département')->assertDontSee('name="section"', false);
        $this->get(route('departures.index', ['service' => $info->id]))->assertSee('name="section"', false)->assertSee('Ali Moussa');
        $this->get(route('departures.index', ['service' => $rh->id]))->assertDontSee('Ali Moussa');

        // Un chef de service ne peut pas filtrer sur un autre service.
        $this->actingAs($this->user('chef.info'))->get(route('departures.index', ['service' => $rh->id]))->assertSessionHasErrors('service');
    }
}
