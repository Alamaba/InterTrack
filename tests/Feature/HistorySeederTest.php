<?php

namespace Tests\Feature;

use App\Models\Departure;
use App\Support\WorkCalendar;
use Database\Seeders\DemoSeeder;
use Database\Seeders\HistoryCleanupSeeder;
use Database\Seeders\HistorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HistorySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_samples_follow_the_working_hours_and_can_be_removed(): void
    {
        $this->seed(DemoSeeder::class);
        $own = Departure::count();
        $this->seed(HistorySeeder::class);

        $calendar = WorkCalendar::get();
        $samples = Departure::where('reason', 'like', HistorySeeder::pattern())->get();
        $this->assertGreaterThan(50, $samples->count());

        foreach ($samples->whereNotNull('departed_at') as $d) {
            $this->assertSame('open', $calendar->state($d->departed_at), $d->departed_at);
            $end = $calendar->day($d->departed_at)[1];
            $this->assertTrue($d->expected_return_at <= $end && $d->returned_at <= $end && $d->returned_at > $d->departed_at);
        }

        $this->seed(HistoryCleanupSeeder::class);
        $this->assertSame($own, Departure::count());
    }
}
