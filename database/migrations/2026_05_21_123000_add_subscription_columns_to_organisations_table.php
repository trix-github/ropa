<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->enum('subscription_status', ['active', 'expired', 'cancelled', 'pending'])->default('pending');
            $table->timestamp('subscription_ends_at')->nullable();
            $table->timestamp('subscription_starts_at')->nullable();
            $table->string('stripe_customer_id')->nullable();
            $table->string('stripe_subscription_id')->nullable();
            $table->enum('subscription_plan', ['monthly', 'yearly'])->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropColumn([
                'subscription_status', 
                'subscription_ends_at', 
                'subscription_starts_at',
                'stripe_customer_id',
                'stripe_subscription_id',
                'subscription_plan'
            ]);
        });
    }
};