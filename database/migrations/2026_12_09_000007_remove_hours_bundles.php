<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Removes the hours bundle feature (owner, 2026-12-09): "hours" meant plans whose duration is
 * counted in hours, not a bundle of hours used within days. The three migrations that added it
 * (2026_12_09_000001…000003) already ran, so they stay and this one undoes them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('subscription_usages');

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('included_minutes_snapshot');
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('included_hours');
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedSmallInteger('included_hours')->nullable()->after('duration_days');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedInteger('included_minutes_snapshot')->nullable()->after('max_freeze_days_snapshot');
        });

        Schema::create('subscription_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->date('used_on');
            $table->unsignedInteger('minutes');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();

            $table->index(['subscription_id', 'used_on']);
        });
    }
};
