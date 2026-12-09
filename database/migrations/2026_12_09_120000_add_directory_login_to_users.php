<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vrai : la personne se connecte avec son compte de l'annuaire. Faux : mot de passe propre à InterTrack.
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('directory_login')->default(true)->after('must_change_password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('directory_login');
        });
    }
};
