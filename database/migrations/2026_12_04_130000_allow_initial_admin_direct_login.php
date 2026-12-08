<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Allow the configured initial administrator to sign in without a forced
     * password change. Temporary passwords issued to other users stay intact.
     */
    public function up(): void
    {
        DB::table('users')
            ->where('is_initial_admin', true)
            ->update(['must_change_password' => false]);
    }

    /**
     * The prior value cannot be restored reliably after users have signed in.
     */
    public function down(): void
    {
        // Intentionally irreversible data update.
    }
};
