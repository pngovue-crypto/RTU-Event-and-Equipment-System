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
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('role_name')->unique();
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('permission_name')->unique();
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['role_id', 'permission_id']);
        });

        $timestamp = now();
        DB::table('roles')->insert([
            ['role_name' => 'Admin', 'slug' => 'admin', 'description' => 'Full administrative access.', 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['role_name' => 'MISO Staff', 'slug' => 'staff', 'description' => 'Authorized MISO operations access.', 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ['role_name' => 'Department User', 'slug' => 'department_user', 'description' => 'Department event and equipment request access.', 'created_at' => $timestamp, 'updated_at' => $timestamp],
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->string('employee_id')->nullable()->unique();
            $table->string('username')->nullable()->unique();
            $table->foreignId('role_id')->nullable()->constrained('roles')->restrictOnDelete();
            $table->string('status')->default('active')->index();
            $table->boolean('is_initial_admin')->default(false);
        });

        $roleIds = DB::table('roles')->pluck('id', 'slug');
        $initialAdminAssigned = false;

        DB::table('users')->orderBy('id')->chunkById(100, function ($users) use ($roleIds, &$initialAdminAssigned): void {
            foreach ($users as $user) {
                $legacyRole = strtolower((string) $user->role);
                $roleSlug = in_array($legacyRole, ['admin', 'super_admin'], true)
                    ? 'admin'
                    : ($legacyRole === 'staff' ? 'staff' : 'department_user');
                $isInitialAdmin = $roleSlug === 'admin' && ! $initialAdminAssigned;
                $initialAdminAssigned = $initialAdminAssigned || $isInitialAdmin;
                $accountId = $user->account_id ?: null;

                DB::table('users')->where('id', $user->id)->update([
                    'employee_id' => $accountId,
                    'username' => $accountId,
                    'role_id' => $roleIds[$roleSlug],
                    'status' => strtolower((string) $user->account_status) === 'active' ? 'active' : 'inactive',
                    'is_initial_admin' => $isInitialAdmin,
                ]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropUnique(['employee_id']);
            $table->dropUnique(['username']);
            $table->dropIndex(['status']);
            $table->dropColumn(['employee_id', 'username', 'role_id', 'status', 'is_initial_admin']);
        });

        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
