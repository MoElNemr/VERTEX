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
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropForeign(['assigned_to']);
        });

        DB::table('orders')
            ->whereNotNull('assigned_to')
            ->whereNotIn('assigned_to', DB::table('team_members')->select('id'))
            ->update(['assigned_to' => null]);

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreign('assigned_to')
                ->references('id')
                ->on('team_members')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropForeign(['assigned_to']);
        });

        DB::table('orders')
            ->whereNotNull('assigned_to')
            ->whereNotIn('assigned_to', DB::table('users')->select('id'))
            ->update(['assigned_to' => null]);

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreign('assigned_to')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }
};
