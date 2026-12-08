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
        Schema::table('import_batches', function (Blueprint $table) {
            $table->unsignedInteger('successful_records')->default(0);
            $table->unsignedInteger('failed_records')->default(0);
        });

        Schema::table('import_errors', function (Blueprint $table) {
            $table->string('username')->nullable();
            $table->string('status')->default('failed');
            $table->text('error_message')->nullable();
        });

        DB::table('import_batches')->update([
            'successful_records' => DB::raw('created_count + updated_count'),
            'failed_records' => DB::raw('invalid_count'),
        ]);

        DB::table('import_errors')->update(['error_message' => DB::raw('errors')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('import_errors', function (Blueprint $table) {
            $table->dropColumn(['username', 'status', 'error_message']);
        });

        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropColumn(['successful_records', 'failed_records']);
        });
    }
};
