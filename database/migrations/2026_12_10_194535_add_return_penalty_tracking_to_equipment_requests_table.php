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
            $table->timestamp('return_reported_at')->nullable()->after('return_note');
            $table->text('return_report_reason')->nullable()->after('return_reported_at');
            $table->string('penalty_department', 150)->nullable()->after('return_report_reason');
            $table->dateTime('suspension_ends_at')->nullable()->after('penalty_department');
            $table->decimal('penalty_fee_amount', 10, 2)->nullable()->after('suspension_ends_at');
            $table->timestamp('penalty_fee_paid_at')->nullable()->after('penalty_fee_amount');
            $table->index(['penalty_department', 'suspension_ends_at']);
            $table->index(['status', 'return_requested_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('equipment_requests', function (Blueprint $table) {
            $table->dropIndex(['penalty_department', 'suspension_ends_at']);
            $table->dropIndex(['status', 'return_requested_at']);
            $table->dropColumn([
                'return_reported_at',
                'return_report_reason',
                'penalty_department',
                'suspension_ends_at',
                'penalty_fee_amount',
                'penalty_fee_paid_at',
            ]);
        });
    }
};
