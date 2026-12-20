<?php

namespace Database\Seeders;

use App\Models\Departure;
use Illuminate\Database\Seeder;

/** Supprime uniquement l'historique ajouté par HistorySeeder. */
class HistoryCleanupSeeder extends Seeder
{
    public function run(): void
    {
        $count = Departure::where('reason', 'like', HistorySeeder::pattern())->delete();

        $this->command?->info($count.' départs d\'exemple supprimés.');
    }
}
