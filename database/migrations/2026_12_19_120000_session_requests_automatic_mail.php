<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Plus de décision des chefs : le courriel part tout seul à l'heure limite, regroupé par jour.
    public function up(): void
    {
        DB::table('session_requests')->where('status', 'approved')->update(['status' => 'sent']);
        DB::table('session_requests')->where('status', 'rejected')->update(['status' => 'cancelled']);

        Schema::table('session_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['decided_at', 'decision_note']);
        });
    }

    public function down(): void
    {
        Schema::table('session_requests', function (Blueprint $table) {
            $table->foreignId('decided_by')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
        });
    }
};
