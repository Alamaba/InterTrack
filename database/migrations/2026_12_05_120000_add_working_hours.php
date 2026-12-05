<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('opens', 5);
            $table->string('closes', 5);
            $table->string('break_starts', 5)->nullable();
            $table->string('break_ends', 5)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('day')->unique();
            $table->string('name', 80);
            $table->timestamps();
        });

        Schema::table('departures', fn (Blueprint $table) => $table->boolean('return_unconfirmed')->default(false));

        DB::table('work_periods')->insert([
            'name' => 'Horaire normal', 'opens' => '08:00', 'closes' => '16:45',
            'break_starts' => '12:00', 'break_ends' => '14:00', 'is_default' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('departures', fn (Blueprint $table) => $table->dropColumn('return_unconfirmed'));
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('work_periods');
    }
};
