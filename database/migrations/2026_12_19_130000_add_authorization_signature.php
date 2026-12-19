<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Signature du chef qui approuve, placée où il veut sur la fiche (en % de l'exemplaire).
        Schema::table('departures', function (Blueprint $table) {
            $table->longText('authorization_signature')->nullable();
            $table->decimal('authorization_x', 5, 2)->nullable();
            $table->decimal('authorization_y', 5, 2)->nullable();
            $table->decimal('authorization_w', 5, 2)->nullable();
            $table->timestamp('authorization_signed_at')->nullable();
        });

        // Dernière signature de l'utilisateur, proposée pour la prochaine fiche.
        Schema::table('users', function (Blueprint $table) {
            $table->longText('signature')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('departures', function (Blueprint $table) {
            $table->dropColumn(['authorization_signature', 'authorization_x', 'authorization_y', 'authorization_w', 'authorization_signed_at']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('signature');
        });
    }
};
