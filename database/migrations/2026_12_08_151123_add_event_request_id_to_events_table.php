<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('event_request_id')
                ->nullable()
                ->unique()
                ->constrained()
                ->nullOnDelete();
        });

        DB::table('events')
            ->whereNull('event_request_id')
            ->orderBy('id')
            ->chunkById(100, function (Collection $events): void {
                foreach ($events as $event) {
                    $eventRequestId = DB::table('event_requests')
                        ->where('status', 'approved')
                        ->where('title', $event->title)
                        ->where('department', $event->organizing_department)
                        ->where('venue', $event->venue)
                        ->where('starts_at', $event->starts_at)
                        ->where('ends_at', $event->ends_at)
                        ->whereNotIn('id', DB::table('events')
                            ->whereNotNull('event_request_id')
                            ->select('event_request_id'))
                        ->orderBy('id')
                        ->value('id');

                    if ($eventRequestId !== null) {
                        DB::table('events')
                            ->where('id', $event->id)
                            ->update(['event_request_id' => $eventRequestId]);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropForeign(['event_request_id']);
            $table->dropUnique(['event_request_id']);
            $table->dropColumn('event_request_id');
        });
    }
};
