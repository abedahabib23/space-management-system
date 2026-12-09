<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->decimal('price_snapshot', 10, 2);
            $table->unsignedInteger('duration_days_snapshot');
            $table->unsignedInteger('max_freeze_days_snapshot');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->enum('status', ['pending_payment', 'scheduled', 'active', 'frozen', 'expired', 'cancelled']);
            $table->foreignId('subscriber_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('previous_subscription_id')->nullable()->constrained('subscriptions')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'ends_on']);
            $table->index(['subscriber_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
