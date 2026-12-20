<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Une sortie professionnelle n'a pas d'heure de retour : elle se clôt au « Je suis rentré(e) ».
        Schema::table('departures', fn (Blueprint $table) => $table->dateTime('expected_return_at')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('departures', fn (Blueprint $table) => $table->dateTime('expected_return_at')->nullable(false)->change());
    }
};
