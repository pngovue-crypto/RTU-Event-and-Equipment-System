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
            $table->timestamp('overdue_reminded_at')->nullable()->after('penalty_fee_paid_at');
            $table->timestamp('overdue_schedule_adjusted_at')->nullable()->after('overdue_reminded_at');
            $table->index(['status', 'expected_return_at', 'overdue_reminded_at'], 'equipment_overdue_reminders_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('equipment_requests', function (Blueprint $table) {
            $table->dropIndex('equipment_overdue_reminders_index');
            $table->dropColumn(['overdue_reminded_at', 'overdue_schedule_adjusted_at']);
        });
    }
};
