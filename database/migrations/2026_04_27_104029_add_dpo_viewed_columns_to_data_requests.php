<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('data_requests', function (Blueprint $table) {
            $table->timestamp('dpo_viewed_at')->nullable()->after('revision_feedback');
            $table->foreignId('dpo_viewed_by')->nullable()->after('dpo_viewed_at')->constrained('users');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('data_requests', function (Blueprint $table) {
            //
        });
    }
};
