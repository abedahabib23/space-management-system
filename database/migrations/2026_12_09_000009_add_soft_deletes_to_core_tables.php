<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff, plans and subscribers can be deleted and restored by an Admin (D-38…D-41).
 * Deleted rows are kept (soft delete) with who deleted them. A deleted subscriber's
 * subscriptions, payments and freezes are soft deleted with them, so they get deleted_at only.
 *
 * deleted_by is added with plain SQL (GOTCHA-007): on SQLite, foreignId()->constrained() on an
 * existing table rebuilds it, and the rebuild drops the enum CHECK constraints and fails on the
 * lower(name) expression index of plans. A nullable column with REFERENCES needs no rebuild,
 * and the statement gives PostgreSQL the same column and constraint name as foreignId().
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'plans', 'subscribers'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->softDeletes();
            });

            DB::statement("ALTER TABLE {$tableName} ADD COLUMN deleted_by bigint CONSTRAINT {$tableName}_deleted_by_foreign REFERENCES users (id) ON DELETE RESTRICT");
        }

        foreach (['subscriptions', 'payments', 'subscription_freezes'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    /**
     * On SQLite, dropping the foreign key rebuilds the table, so the expression index is
     * dropped first and re-created afterwards with the SQL of 2026_12_08_000003.
     */
    public function down(): void
    {
        foreach (['subscription_freezes', 'payments', 'subscriptions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }

        DB::statement('DROP INDEX plans_name_lower_unique');

        foreach (['subscribers', 'plans', 'users'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('deleted_by');
                $table->dropSoftDeletes();
            });
        }

        DB::statement('CREATE UNIQUE INDEX plans_name_lower_unique ON plans (lower(name))');
    }
};
