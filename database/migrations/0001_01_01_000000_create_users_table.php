<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->noActionOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['department_id', 'name']);
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->noActionOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['service_id', 'name']);
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('phone', 30)->nullable();
            $table->string('role', 30)->index();
            $table->foreignId('department_id')->nullable()->constrained()->noActionOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->noActionOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->noActionOnDelete();
            $table->boolean('is_active')->default(true);
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('departures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->noActionOnDelete();
            $table->foreignId('service_id')->constrained()->noActionOnDelete();
            $table->foreignId('section_id')->constrained()->noActionOnDelete();
            $table->string('type', 20);
            $table->string('status', 20)->index();
            $table->string('destination')->nullable();
            $table->text('reason');
            $table->dateTime('departed_at')->nullable();
            $table->dateTime('expected_return_at');
            $table->dateTime('returned_at')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->noActionOnDelete();
            $table->dateTime('validated_at')->nullable();
            $table->string('refusal_reason')->nullable();
            $table->timestamps();
            $table->index(['service_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['departures', 'sessions', 'users', 'sections', 'services', 'departments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
