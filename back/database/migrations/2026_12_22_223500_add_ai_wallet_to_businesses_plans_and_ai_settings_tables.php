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
        Schema::table('businesses', function (Blueprint $table): void {
            $table->decimal('free_ai_balance', 12, 4)->default(0)->after('order_webhook_url');
            $table->decimal('paid_ai_balance', 12, 4)->default(0)->after('free_ai_balance');
        });

        Schema::table('plans', function (Blueprint $table): void {
            $table->decimal('included_ai_credit_egp', 12, 4)->default(50.0000)->after('daily_summarize_limit');
        });

        Schema::table('business_ai_settings', function (Blueprint $table): void {
            $table->boolean('ai_paused_for_billing')->default(false)->after('followup_message');
            $table->string('ai_pause_reason', 80)->nullable()->after('ai_paused_for_billing');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('business_ai_settings', function (Blueprint $table): void {
            $table->dropColumn(['ai_paused_for_billing', 'ai_pause_reason']);
        });

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn('included_ai_credit_egp');
        });

        Schema::table('businesses', function (Blueprint $table): void {
            $table->dropColumn(['free_ai_balance', 'paid_ai_balance']);
        });
    }
};
