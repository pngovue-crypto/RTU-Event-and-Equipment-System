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
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_id')->nullable()->unique()->after('id');
            $table->string('role')->default('department_user')->after('account_id');
            $table->string('first_name')->nullable()->after('name');
            $table->string('middle_name')->nullable()->after('first_name');
            $table->string('last_name')->nullable()->after('middle_name');
            $table->string('department')->nullable()->after('last_name');
            $table->string('position')->nullable()->after('department');
            $table->string('user_type')->nullable()->after('position');
            $table->string('course')->nullable()->after('user_type');
            $table->string('year_level')->nullable()->after('course');
            $table->string('account_status')->default('active')->after('year_level');
            $table->timestamp('last_login_at')->nullable()->after('account_status');
            $table->timestamp('last_activity_at')->nullable()->after('last_login_at');
            $table->boolean('must_change_password')->default(false)->after('last_activity_at');
            $table->timestamp('temp_password_issued_at')->nullable()->after('must_change_password');

            $table->index(['role', 'account_status']);
            $table->index(['department', 'user_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'account_status']);
            $table->dropIndex(['department', 'user_type']);
            $table->dropColumn([
                'account_id',
                'role',
                'first_name',
                'middle_name',
                'last_name',
                'department',
                'position',
                'user_type',
                'course',
                'year_level',
                'account_status',
                'last_login_at',
                'last_activity_at',
                'must_change_password',
                'temp_password_issued_at',
            ]);
        });
    }
};
