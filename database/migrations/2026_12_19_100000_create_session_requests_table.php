<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->noActionOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->noActionOnDelete();
            $table->date('work_date');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('reason', 300);
            // Agents concernés, tels qu'ils figurent dans le courriel : [{id, name, username}].
            $table->json('agents');
            $table->string('status', 12)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->timestamp('mailed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_requests');
    }
};
