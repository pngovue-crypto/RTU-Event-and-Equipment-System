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
            $table->string('request_type')->default('borrow')->after('purpose');
            $table->string('event_name')->nullable()->after('request_type');
            $table->string('venue')->nullable()->after('event_name');
            $table->dateTime('starts_at')->nullable()->after('needed_on');
            $table->dateTime('ends_at')->nullable()->after('starts_at');
            $table->dateTime('expected_return_at')->nullable()->after('ends_at');
            $table->dateTime('pickup_deadline_at')->nullable()->after('expected_return_at');
            $table->dateTime('picked_up_at')->nullable()->after('pickup_deadline_at');
            $table->timestamp('violation_at')->nullable()->after('processed_at');
            $table->text('violation_reason')->nullable()->after('violation_at');

            $table->index(['equipment_id', 'status', 'starts_at'], 'equipment_request_booking_index');
            $table->index(['status', 'expected_return_at'], 'equipment_request_due_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('equipment_requests', function (Blueprint $table) {
            $table->dropIndex('equipment_request_booking_index');
            $table->dropIndex('equipment_request_due_index');
            $table->dropColumn([
                'request_type',
                'event_name',
                'venue',
                'starts_at',
                'ends_at',
                'expected_return_at',
                'pickup_deadline_at',
                'picked_up_at',
                'violation_at',
                'violation_reason',
            ]);
        });
    }
};
