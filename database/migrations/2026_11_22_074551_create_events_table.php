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
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description');
            $table->string('category');
            $table->string('organizing_department');
            $table->string('venue');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('image_path')->nullable();
            $table->boolean('miso_approved')->default(false);
            $table->boolean('is_published')->default(false);
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['miso_approved', 'is_published', 'starts_at'], 'events_public_schedule_index');
            $table->index(['category', 'organizing_department'], 'events_category_department_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
