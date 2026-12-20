<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departures', function (Blueprint $table) {
            $table->unsignedSmallInteger('extended_minutes')->default(0);
            $table->unsignedSmallInteger('extension_requested')->nullable();
            $table->string('extension_note', 150)->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->noActionOnDelete();
            $table->dateTime('late_notified_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('photo_path')->nullable();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('photo_path'));
        Schema::table('departures', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn(['extended_minutes', 'extension_requested', 'extension_note', 'late_notified_at']);
        });
    }
};
