<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_freezes', function (Blueprint $table) {
            $table->id();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedInteger('days');
            $table->enum('status', ['planned', 'running', 'ended', 'cancelled'])->default('planned');
            $table->string('reason', 500)->nullable();
            $table->date('unfrozen_on')->nullable();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->foreignId('performed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('unfrozen_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['subscription_id', 'status']);
            $table->index(['status', 'starts_on']);
            $table->index(['status', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_freezes');
    }
};
