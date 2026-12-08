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
        Schema::create('equipment', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description');
            $table->string('category');
            $table->string('availability_status')->default('available');
            $table->unsignedInteger('quantity')->default(0);
            $table->string('image_path')->nullable();
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            $table->index(['is_public', 'availability_status', 'category'], 'equipment_public_catalog_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('equipment');
    }
};
