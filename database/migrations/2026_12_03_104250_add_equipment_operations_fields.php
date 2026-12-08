<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->unsignedInteger('available_quantity')->default(0)->after('quantity');
            $table->unsignedInteger('borrowed_quantity')->default(0)->after('available_quantity');
            $table->string('condition')->default('Good')->after('borrowed_quantity');
        });

        DB::table('equipment')->update([
            'available_quantity' => DB::raw('quantity'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->dropColumn(['available_quantity', 'borrowed_quantity', 'condition']);
        });
    }
};
