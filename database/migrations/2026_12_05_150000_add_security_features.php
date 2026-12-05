<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false);
            $table->unsignedInteger('session_version')->default(0);
            $table->text('mfa_secret')->nullable();
            $table->text('mfa_recovery_codes')->nullable();
            $table->dateTime('mfa_enabled_at')->nullable();
            $table->unsignedBigInteger('mfa_last_step')->nullable();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor', 120);
            $table->string('action', 60)->index();
            $table->string('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->dateTime('created_at')->index();
        });

        // Les comptes encore protégés par un mot de passe publié doivent le changer sans attendre.
        foreach (DB::table('users')->get(['id', 'password']) as $user) {
            if (Hash::check('admin12345', $user->password) || Hash::check('demo12345', $user->password)) {
                DB::table('users')->where('id', $user->id)->update(['must_change_password' => true]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'must_change_password', 'session_version', 'mfa_secret', 'mfa_recovery_codes', 'mfa_enabled_at', 'mfa_last_step',
        ]));
    }
};
