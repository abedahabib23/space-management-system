<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plans whose duration is counted in hours (D-33…D-36). Existing rows stay day-based
 * through the defaults. An hourly subscription keeps its exact period in starts_at/ends_at;
 * starts_on/ends_on hold its (single) day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->enum('duration_unit', ['days', 'hours'])->default('days');
            $table->unsignedTinyInteger('duration_hours')->nullable();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->enum('duration_unit_snapshot', ['days', 'hours'])->default('days');
            $table->unsignedTinyInteger('duration_hours_snapshot')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();

            $table->index(['status', 'starts_at']);
            $table->index(['status', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['status', 'starts_at']);
            $table->dropIndex(['status', 'ends_at']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['duration_unit_snapshot', 'duration_hours_snapshot', 'starts_at', 'ends_at']);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['duration_unit', 'duration_hours']);
        });
    }
};
