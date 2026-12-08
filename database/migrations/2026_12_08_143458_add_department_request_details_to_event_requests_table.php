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
        Schema::table('event_requests', function (Blueprint $table) {
            $table->unsignedInteger('expected_participants')->nullable();
            $table->json('equipment_requirements')->nullable();
            $table->text('requester_remarks')->nullable();
            $table->json('supporting_files')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('event_requests', function (Blueprint $table) {
            $table->dropColumn([
                'expected_participants',
                'equipment_requirements',
                'requester_remarks',
                'supporting_files',
            ]);
        });
    }
};
