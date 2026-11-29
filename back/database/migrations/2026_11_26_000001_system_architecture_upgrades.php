<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            if (! Schema::hasColumn('plans', 'daily_summarize_limit')) {
                $table->unsignedInteger('daily_summarize_limit')->nullable()->default(20)->after('monthly_ai_quota');
            }
            if (! Schema::hasColumn('plans', 'is_trial_default')) {
                $table->boolean('is_trial_default')->default(false)->after('is_active');
            }
        });

        Schema::table('conversations', function (Blueprint $table) {
            if (! Schema::hasColumn('conversations', 'ai_enabled')) {
                $table->boolean('ai_enabled')->default(true)->after('status');
            }
            if (! Schema::hasColumn('conversations', 'ai_paused_until')) {
                $table->timestamp('ai_paused_until')->nullable()->after('ai_enabled');
            }
            if (! Schema::hasColumn('conversations', 'first_response_at')) {
                $table->timestamp('first_response_at')->nullable()->after('last_message_at');
            }

            $table->index(
                ['business_id', 'assigned_to', 'status', 'last_message_at'],
                'conversations_inbox_routing_index'
            );
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->enum('status', ['pending', 'sent', 'delivered', 'read', 'failed'])
                ->default('pending')
                ->change();

            $table->index(['conversation_id', 'created_at'], 'messages_conversation_created_index');
        });

        Schema::table('message_attachments', function (Blueprint $table) {
            if (! Schema::hasColumn('message_attachments', 'disk')) {
                $table->string('disk', 30)->default('local')->after('message_id');
            }

            $table->text('file_path')->nullable()->change();

            if (! Schema::hasColumn('message_attachments', 'expires_at')) {
                $table->timestamp('expires_at')->nullable()->index();
            }
            if (! Schema::hasColumn('message_attachments', 'is_expired')) {
                $table->boolean('is_expired')->default(false);
            }
        });

        Schema::table('business_ai_settings', function (Blueprint $table) {
            $table->string('provider')->default('groq')->change();
            $table->string('ai_model')->default('llama-3.3-70b-versatile')->change();
        });

        DB::table('business_team_member')
            ->where(function ($query) {
                $query->whereNull('role')
                    ->orWhere('role', 'agent');
            })
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('team_members')
                    ->whereColumn('team_members.id', 'business_team_member.team_member_id')
                    ->whereNotNull('team_members.role');
            })
            ->update([
                'role' => DB::raw('(SELECT team_members.role FROM team_members WHERE team_members.id = business_team_member.team_member_id)'),
            ]);

        Schema::table('tiktok_accounts', function (Blueprint $table) {
            $table->text('avatar_url')->nullable()->change();
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->text('avatar')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('avatar')->nullable()->change();
        });

        Schema::table('tiktok_accounts', function (Blueprint $table) {
            $table->string('avatar_url')->nullable()->change();
        });

        Schema::table('business_ai_settings', function (Blueprint $table) {
            $table->string('provider')->default('openai')->change();
            $table->string('ai_model')->default('gpt-4o-mini')->change();
        });

        Schema::table('message_attachments', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('message_attachments', 'disk')) {
                $cols[] = 'disk';
            }
            if (Schema::hasColumn('message_attachments', 'expires_at')) {
                $table->dropIndex(['expires_at']);
                $cols[] = 'expires_at';
            }
            if (Schema::hasColumn('message_attachments', 'is_expired')) {
                $cols[] = 'is_expired';
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }

            $table->string('file_path')->nullable(false)->change();
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_conversation_created_index');
            $table->enum('status', ['sent', 'delivered', 'read', 'failed'])
                ->default('sent')
                ->change();
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex('conversations_inbox_routing_index');
            $cols = [];
            foreach (['ai_enabled', 'ai_paused_until', 'first_response_at'] as $col) {
                if (Schema::hasColumn('conversations', $col)) {
                    $cols[] = $col;
                }
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('plans', function (Blueprint $table) {
            $cols = [];
            foreach (['daily_summarize_limit', 'is_trial_default'] as $col) {
                if (Schema::hasColumn('plans', $col)) {
                    $cols[] = $col;
                }
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
