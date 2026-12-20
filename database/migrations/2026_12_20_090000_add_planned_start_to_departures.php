<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departures', function (Blueprint $table) {
            // Heure de départ souhaitée (demande personnelle) : vide = dès l'accord du chef.
            $table->dateTime('planned_start_at')->nullable()->after('reason');
        });
    }

    public function down(): void
    {
        Schema::table('departures', fn (Blueprint $table) => $table->dropColumn('planned_start_at'));
    }
};
