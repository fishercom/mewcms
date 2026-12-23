<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-in rules per profile: two-step verification required, and how many days a
 * password lasts (null: it never expires). Users remember when they last set a password.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->boolean('require_two_factor')->default(false)->after('all_sites');
            $table->unsignedSmallInteger('password_max_age_days')->nullable()->after('require_two_factor');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('password_changed_at')->nullable()->after('password');
        });

        // Existing passwords count from today, so turning a policy on later asks nobody at once
        DB::table('users')->update(['password_changed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->dropColumn(['require_two_factor', 'password_max_age_days']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('password_changed_at');
        });
    }
};
