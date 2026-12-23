<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_logins', function (Blueprint $table): void {
            // Why a sign-in failed: "password" or "two_factor"
            $table->string('failure', 20)->nullable()->after('successful');
        });
    }

    public function down(): void
    {
        Schema::table('user_logins', function (Blueprint $table): void {
            $table->dropColumn('failure');
        });
    }
};
