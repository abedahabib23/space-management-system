<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hours bundles: a plan may include a number of hours to use within its duration.
 * Null means unlimited access during the plan's days (the existing day plans).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedSmallInteger('included_hours')->nullable()->after('duration_days');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedInteger('included_minutes_snapshot')->nullable()->after('max_freeze_days_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('included_minutes_snapshot');
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('included_hours');
        });
    }
};
