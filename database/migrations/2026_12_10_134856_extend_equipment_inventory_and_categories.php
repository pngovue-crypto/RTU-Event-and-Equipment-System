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
            $table->text('description')->nullable()->change();
        });

        Schema::table('equipment_categories', function (Blueprint $table) {
            $table->boolean('is_system')->default(false)->after('name');
        });

        Schema::table('equipment', function (Blueprint $table) {
            $table->timestamp('voided_at')->nullable()->after('is_public');
            $table->foreignId('voided_by')->nullable()->after('voided_at')->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable()->after('voided_by');
            $table->string('void_previous_availability_status')->nullable()->after('void_reason');
            $table->boolean('void_previous_is_public')->nullable()->after('void_previous_availability_status');
        });

        $now = now();
        $categories = [
            'Audio-Visual Equipment',
            'Audio and Sound Equipment',
            'Computer and IT Equipment',
            'Office Equipment',
            'Furniture and Fixtures',
            'Sports and Recreation Equipment',
            'Electrical Equipment',
            'Event and Stage Equipment',
        ];

        DB::table('equipment_categories')->upsert(
            array_map(fn (string $name): array => [
                'name' => $name,
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ], $categories),
            ['name'],
            ['is_system', 'updated_at'],
        );

        DB::table('equipment_categories')->insertOrIgnore(
            DB::table('equipment')
                ->whereNotNull('category')
                ->where('category', '!=', '')
                ->distinct()
                ->pluck('category')
                ->map(fn (string $name): array => [
                    'name' => $name,
                    'is_system' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
                ->all(),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('equipment')->whereNull('description')->update(['description' => '']);

        Schema::table('equipment', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn([
                'voided_at',
                'void_reason',
                'void_previous_availability_status',
                'void_previous_is_public',
            ]);
            $table->text('description')->nullable(false)->change();
        });

        Schema::table('equipment_categories', function (Blueprint $table) {
            $table->dropColumn('is_system');
        });
    }
};
