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
        Schema::create('equipment_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('equipment_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equipment_id')->constrained('equipment')->restrictOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('condition')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamp('returned_at');
            $table->timestamps();
        });

        Schema::table('event_requests', function (Blueprint $table) {
            $table->text('remarks')->nullable()->after('status');
            $table->foreignId('processed_by')->nullable()->after('remarks')->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable()->after('processed_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('event_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('processed_by');
            $table->dropColumn(['remarks', 'processed_at']);
        });
        Schema::dropIfExists('equipment_returns');
        Schema::dropIfExists('equipment_categories');
    }
};
