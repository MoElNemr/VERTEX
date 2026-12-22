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
        Schema::table('business_ai_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('business_ai_settings', 'followup_enabled')) {
                $table->boolean('followup_enabled')->default(false)->after('reply_delay_seconds');
            }

            if (! Schema::hasColumn('business_ai_settings', 'followup_delay_hours')) {
                $table->unsignedTinyInteger('followup_delay_hours')->default(3)->after('followup_enabled');
            }

            if (! Schema::hasColumn('business_ai_settings', 'followup_message')) {
                $table->text('followup_message')->nullable()->after('followup_delay_hours');
            }
        });

        Schema::table('conversations', function (Blueprint $table): void {
            if (! Schema::hasColumn('conversations', 'followup_sent_at')) {
                $table->timestamp('followup_sent_at')->nullable()->after('first_response_at');
                $table->index(['business_id', 'status', 'last_message_at'], 'conversations_business_status_last_msg_index');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('business_ai_settings', function (Blueprint $table): void {
            $columns = array_values(array_filter([
                Schema::hasColumn('business_ai_settings', 'followup_enabled') ? 'followup_enabled' : null,
                Schema::hasColumn('business_ai_settings', 'followup_delay_hours') ? 'followup_delay_hours' : null,
                Schema::hasColumn('business_ai_settings', 'followup_message') ? 'followup_message' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('conversations', function (Blueprint $table): void {
            if (Schema::hasColumn('conversations', 'followup_sent_at')) {
                $table->dropIndex('conversations_business_status_last_msg_index');
                $table->dropColumn('followup_sent_at');
            }
        });
    }
};
