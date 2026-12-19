<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Drops five unused legacy tables (employees, Peruvian ubigeo tables, and countries)
 * that have no models, routes, or code references anywhere in MewCMS.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Drop in reverse foreign-key order (employees -> ubg_districts -> ubg_provinces -> ubg_departments -> countries)
        Schema::dropIfExists('employees');
        Schema::dropIfExists('ubg_districts');
        Schema::dropIfExists('ubg_provinces');
        Schema::dropIfExists('ubg_departments');
        Schema::dropIfExists('countries');
    }

    public function down(): void
    {
        // Unused legacy tables are not recreated on rollback.
    }
};
