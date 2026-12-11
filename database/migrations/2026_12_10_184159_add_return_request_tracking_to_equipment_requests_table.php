<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('equipment_requests', function (Blueprint $table) {
            $table->timestamp('return_requested_at')->nullable()->after('picked_up_at');
            $table->text('return_note')->nullable()->after('return_requested_at');
            $table->text('schedule_adjustment_note')->nullable()->after('return_note');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('equipment_requests', function (Blueprint $table) {
            $table->dropColumn(['return_requested_at', 'return_note', 'schedule_adjustment_note']);
        });
    }
};
