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
        $duplicates = DB::table('messages')
            ->select('conversation_id', 'platform_message_id', DB::raw('MIN(id) as keep_id'))
            ->whereNotNull('platform_message_id')
            ->groupBy('conversation_id', 'platform_message_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            DB::table('messages')
                ->where('conversation_id', $duplicate->conversation_id)
                ->where('platform_message_id', $duplicate->platform_message_id)
                ->where('id', '!=', $duplicate->keep_id)
                ->delete();
        }

        Schema::table('messages', function (Blueprint $table): void {
            $table->unique(['conversation_id', 'platform_message_id'], 'messages_conversation_platform_message_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropUnique('messages_conversation_platform_message_unique');
        });
    }
};
