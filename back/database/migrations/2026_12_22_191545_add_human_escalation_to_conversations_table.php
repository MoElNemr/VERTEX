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
        Schema::table('conversations', function (Blueprint $table): void {
            if (! Schema::hasColumn('conversations', 'needs_human_attention')) {
                $table->boolean('needs_human_attention')->default(false)->after('ai_enabled');
                $table->index(['business_id', 'needs_human_attention'], 'conversations_business_human_attention_index');
            }

            if (! Schema::hasColumn('conversations', 'escalation_reason')) {
                $table->string('escalation_reason')->nullable()->after('needs_human_attention');
            }

            if (! Schema::hasColumn('conversations', 'ai_paused_until')) {
                $table->timestamp('ai_paused_until')->nullable()->after('escalation_reason');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            if (Schema::hasColumn('conversations', 'needs_human_attention')) {
                $table->dropIndex('conversations_business_human_attention_index');
                $table->dropColumn('needs_human_attention');
            }

            if (Schema::hasColumn('conversations', 'escalation_reason')) {
                $table->dropColumn('escalation_reason');
            }
        });
    }
};
