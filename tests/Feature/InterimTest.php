<?php

namespace Tests\Feature;

use App\Models\Departure;
use App\Models\Interim;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InterimTest extends TestCase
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

    private function designate(string $chief, string $deputy, int $from = 0, int $to = 3)
    {
        return $this->actingAs($this->user($chief))->post(route('interim.store'), [
            'user_id' => $this->user($deputy)->id,
            'starts_on' => today()->addDays($from)->format('Y-m-d'),
            'ends_on' => today()->addDays($to)->format('Y-m-d'),
        ]);
    }

    private function ask(string $username, string $reason): Departure
    {
        $this->actingAs($this->user($username))->post(route('departures.store'), [
            'type' => 'personnel', 'reason' => $reason, 'expected_return_at' => now()->addHour()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();

        return $this->user($username)->openDeparture()->firstOrFail();
    }

    public function test_each_chief_chooses_only_the_right_people(): void
    {
        $this->designate('chef.reseau', 'idris')->assertSessionHasErrors('user_id');
        $this->designate('chef.info', 'ali')->assertSessionHasErrors('user_id');
        $this->designate('chef.reseau', 'ali', -1)->assertSessionHasErrors('starts_on');
        $this->designate('chef.reseau', 'ali', 2, 1)->assertSessionHasErrors('ends_on');
        $this->designate('chef.reseau', 'ali')->assertSessionHasNoErrors();
        // Un seul intérimaire par poste sur une même période.
        $this->designate('chef.reseau', 'fatouma', 1, 5)->assertSessionHasErrors('user_id');
        $this->designate('chef.info', 'chef.reseau')->assertSessionHasNoErrors();
        $this->designate('chef.dep', 'idris')->assertSessionHasNoErrors();

        $this->actingAs($this->user('ali'))->get(route('interim.index'))->assertForbidden();
        // Chacun voit les intérims des postes qu'il gère.
        foreach (['chef.dep' => ['Ali Moussa', 'Omar Farah'], 'chef.info' => ['Omar Farah'], 'chef.reseau' => ['Ali Moussa']] as $name => $deputies) {
            $page = $this->actingAs($this->user($name))->get(route('interim.index'))->assertOk()->assertSee('Intérim en cours');
            foreach ($deputies as $deputy) {
                $page->assertSee($deputy);
            }
        }

        // Un chef ne met pas fin à l'intérim d'un poste qui n'est pas le sien.
        $support = Interim::where('user_id', $this->user('idris')->id)->firstOrFail();
        $this->actingAs($this->user('chef.reseau'))->delete(route('interim.destroy', $support))->assertForbidden();
        $this->actingAs($this->user('chef.dep'))->delete(route('interim.destroy', $support))->assertSessionHas('success');
        $this->assertSame('termine', $support->fresh()->state());
    }

    public function test_agent_replaces_the_section_chief_for_the_period_only(): void
    {
        $departure = $this->ask('fatouma', 'Motif de Fatouma');

        $this->actingAs($this->user('ali'))->get(route('validations.index'))->assertForbidden();
        $this->post(route('validations.approve', $departure))->assertForbidden();

        $this->designate('chef.reseau', 'ali')->assertSessionHasNoErrors();
        $this->assertSame(1, $this->user('ali')->notifications()->count());

        $this->actingAs($this->user('ali'))->get(route('dashboard'))->assertSee('Vous assurez l', false)->assertSee('Motif de Fatouma');
        $this->get(route('validations.index'))->assertSee('Motif de Fatouma')->assertDontSee('Rendez-vous médical');
        // Pas sur une autre section.
        $this->post(route('validations.approve', $this->user('hodan')->openDeparture()->firstOrFail()))->assertForbidden();
        $this->post(route('validations.approve', $departure))->assertSessionHas('success');

        // Le chef garde ses droits.
        $this->assertTrue($departure->fresh()->isManagedBy($this->user('chef.reseau')));

        // Après la période, plus rien.
        $this->travelTo(today()->addDays(5)->setTime(11, 0));
        $this->assertFalse($this->user('ali')->canValidate());
        $this->assertFalse($departure->fresh()->detailsVisibleTo($this->user('ali')));
    }

    public function test_section_chief_replaces_the_service_chief(): void
    {
        // Le chef de service est là : le chef de département ne décide pas pour les chefs de section.
        $departure = $this->ask('chef.support', 'Motif de Sagal');
        $this->actingAs($this->user('chef.dep'))->post(route('validations.approve', $departure))->assertForbidden();

        $this->designate('chef.info', 'chef.reseau')->assertSessionHasNoErrors();

        $this->actingAs($this->user('chef.reseau'))->get(route('validations.index'))
            ->assertSee('Motif de Sagal')->assertSee('Rendez-vous médical');
        $this->post(route('validations.approve', $departure))->assertSessionHas('success');

        // La demande de l'intérimaire lui-même revient au chef de département.
        $own = $this->ask('chef.reseau', 'Motif d\'Omar');
        $this->post(route('validations.approve', $own))->assertForbidden();
        $this->assertSame(1, $this->user('chef.dep')->notifications()->count());
        $this->actingAs($this->user('chef.dep'))->get(route('validations.index'))->assertSee('Motif d\'Omar');
        $this->post(route('validations.approve', $own))->assertSessionHas('success');
    }

    public function test_interim_is_alerted_and_loses_it_when_moved(): void
    {
        $this->designate('chef.reseau', 'ali')->assertSessionHasNoErrors();
        $this->ask('fatouma', 'Rendez-vous');
        $this->assertSame(2, $this->user('ali')->notifications()->count());

        $this->user('ali')->update(['section_id' => $this->user('idris')->section_id]);
        $this->assertFalse($this->user('ali')->canValidate());
        $this->assertSame('sans_effet', Interim::firstOrFail()->state());
    }
}
