<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->noActionOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->noActionOnDelete();

            // Ce qui figure sur le papier, tel qu'il a été signé.
            $table->string('civility', 4);
            $table->string('name');
            $table->string('employee', 100)->nullable();
            $table->string('unit', 150);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('working_days');
            $table->unsignedSmallInteger('days_off');
            $table->date('resumes_on');
            $table->unsignedSmallInteger('unpaid_days')->default(0);
            $table->longText('signature');

            $table->dateTime('seen_at')->nullable();
            $table->foreignId('seen_by')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamps();

            $table->index(['service_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
