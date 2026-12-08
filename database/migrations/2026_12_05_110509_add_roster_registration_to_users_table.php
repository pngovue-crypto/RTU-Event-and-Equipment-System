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
            $table->boolean('registration_eligible')->default(false)->after('must_change_password');
            $table->text('deactivation_reason')->nullable()->after('account_status');
        });

        Schema::create('account_registration_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64);
            $table->string('email');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_registration_tokens');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['registration_eligible', 'deactivation_reason']);
        });
    }
};
