<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Plan names are unique regardless of case (owner decision, 2026-12-08).
     * An expression index works on both PostgreSQL and SQLite.
     */
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX plans_name_lower_unique ON plans (lower(name))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX plans_name_lower_unique');
    }
};
