<?php

namespace Tests\Feature;

use App\Enums\DepartureStatus;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkPeriod;
use App\Support\Alerts;
use App\Support\WorkCalendar;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class WorkingHoursTest extends TestCase
{
    use RefreshDatabase;

    private function at(string $when): Carbon
    {
        return Carbon::parse($when);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function departure(string $from, string $expected): \App\Models\Departure
    {
        $this->seed(DemoSeeder::class);
        $agent = $this->user('fatouma');

        return $agent->departures()->create([
            'service_id' => $agent->service_id, 'section_id' => $agent->section_id, 'type' => 'professionnel', 'status' => 'en_cours',
            'destination' => 'Mairie', 'reason' => 'Essai', 'departed_at' => $this->at($from), 'expected_return_at' => $this->at($expected),
        ]);
    }

    public function test_only_working_time_counts(): void
    {
        $calendar = WorkCalendar::get();

        // Mardi : 11h30 à 14h15 = 30 min avant la pause + 15 après.
        $this->assertSame(45, $calendar->minutesBetween($this->at('2026-12-08 11:30'), $this->at('2026-12-08 14:15')));
        // Journée complète, puis du jeudi soir au dimanche matin (vendredi et samedi : repos).
        $this->assertSame(405, $calendar->minutesBetween($this->at('2026-12-08 00:00'), $this->at('2026-12-08 23:59')));
        $this->assertSame(45 + 60, $calendar->minutesBetween($this->at('2026-12-03 16:00'), $this->at('2026-12-06 09:00')));
        $this->assertSame('14:30', $calendar->addMinutes($this->at('2026-12-08 11:30'), 60)->format('H:i'));
        $this->assertSame('16:45', $calendar->addMinutes($this->at('2026-12-08 16:00'), 120)->format('H:i'));
        $this->assertSame('2026-12-06 08:00', $calendar->nextOpening($this->at('2026-12-03 17:00'))->format('Y-m-d H:i'));
    }

    public function test_summer_period_and_holidays(): void
    {
        WorkPeriod::create(['name' => 'Été', 'starts_on' => '2027-06-01', 'ends_on' => '2027-09-15', 'opens' => '08:00', 'closes' => '14:45']);
        $this->assertSame(405, WorkCalendar::get()->minutesBetween($this->at('2027-06-15 00:00'), $this->at('2027-06-15 23:59')));
        $this->assertSame('14:45', WorkCalendar::get()->day($this->at('2027-06-15'))[1]->format('H:i'));
        $this->assertSame('16:45', WorkCalendar::get()->day($this->at('2027-09-16'))[1]->format('H:i'));

        Holiday::create(['day' => '2026-12-08', 'name' => 'Fête']);
        $this->assertFalse(WorkCalendar::get()->isOpen($this->at('2026-12-08 10:00')));
    }

    public function test_no_lateness_during_the_break(): void
    {
        $departure = $this->departure('2026-12-08 11:00', '2026-12-08 12:00');
        $this->travelTo($this->at('2026-12-08 13:30'));
        $this->assertFalse($departure->isLate());

        $this->travelTo($this->at('2026-12-08 14:20'));
        $this->assertSame(20, $departure->lateMinutes());
    }

    public function test_forgotten_return_is_closed_at_the_end_of_the_day_and_can_be_corrected(): void
    {
        $departure = $this->departure('2026-12-03 10:00', '2026-12-03 11:00');

        $this->travelTo($this->at('2026-12-03 17:00'));
        Alerts::closeForgotten();
        $this->assertSame(DepartureStatus::EnCours, $departure->fresh()->status);

        $this->travelTo($this->at('2026-12-05 12:00'));
        Alerts::maintain();
        Alerts::maintain();
        $departure->refresh();
        $this->assertSame(DepartureStatus::Termine, $departure->status);
        $this->assertTrue($departure->return_unconfirmed);
        $this->assertSame('2026-12-03 16:45', $departure->returned_at->format('Y-m-d H:i'));
        $this->assertSame(1, $this->user('chef.reseau')->notifications()->get()->where('data.body', 'Fatouma Ahmed n\'a pas confirmé son retour le 03/12.')->count());

        $this->actingAs($this->user('chef.reseau'))->get(route('departures.index'))->assertSee('Retour non confirmé')->assertSee('Corriger');
        $this->actingAs($this->user('ali'))->post(route('departures.correct', $departure), ['time' => '11:15'])->assertForbidden();
        $this->actingAs($this->user('chef.reseau'))->post(route('departures.correct', $departure), ['time' => '18:00'])->assertSessionHasErrors('time');
        $this->post(route('departures.correct', $departure), ['time' => '11:15'])->assertSessionHasNoErrors();
        $this->assertFalse($departure->fresh()->return_unconfirmed);
        $this->assertSame(75, $departure->fresh()->workedMinutes());
    }

    public function test_departures_only_during_the_day_and_back_the_same_day(): void
    {
        $this->seed(DemoSeeder::class);
        $payload = fn (string $back) => ['type' => 'professionnel', 'destination' => 'Mairie', 'reason' => 'Essai', 'expected_return_at' => $back];
        $this->actingAs($this->user('fatouma'));

        $this->post(route('departures.store'), $payload('2026-12-08T17:30'))->assertSessionHasErrors('expected_return_at');
        $this->post(route('departures.store'), $payload('2026-12-09T09:00'))->assertSessionHasErrors('expected_return_at');

        foreach (['2026-12-08 07:00', '2026-12-08 17:00', '2026-12-11 10:00'] as $closed) {
            $this->travelTo($this->at($closed));
            $this->get(route('departures.create'))->assertRedirect(route('dashboard'));
            $this->get('/')->assertSee('Aucun départ ne peut être signalé');
        }

        $this->assertSame(0, $this->user('fatouma')->departures()->count());
    }

    public function test_admin_manages_the_hours(): void
    {
        $this->seed(DemoSeeder::class);
        $summer = ['name' => 'Été', 'starts_on' => '2027-06-01', 'ends_on' => '2027-09-15', 'opens' => '08:00', 'closes' => '14:45', 'break_starts' => '', 'break_ends' => ''];

        $this->actingAs($this->user('chef.info'))->get(route('admin.schedule.index'))->assertForbidden();
        $this->actingAs($this->user('admin'))->get(route('admin.schedule.index'))->assertOk()->assertSee('Horaire normal');
        $this->post(route('admin.schedule.store'), $summer)->assertSessionHasNoErrors();
        $this->post(route('admin.schedule.store'), ['name' => 'Autre'] + $summer)->assertSessionHasErrors('starts_on');
        $this->post(route('admin.holidays.store'), ['day' => '2027-01-01', 'holiday_name' => 'Nouvel an'])->assertSessionHasNoErrors();
        $this->get(route('admin.schedule.index'))->assertSee('sans pause');
        $this->delete(route('admin.schedule.destroy', WorkPeriod::where('is_default', true)->first()))->assertForbidden();
    }
}
