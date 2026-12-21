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
            if (! Schema::hasColumn('businesses', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('contacts', function (Blueprint $table): void {
            if (! Schema::hasColumn('contacts', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('conversations', function (Blueprint $table): void {
            if (! Schema::hasColumn('conversations', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            if (Schema::hasColumn('conversations', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('contacts', function (Blueprint $table): void {
            if (Schema::hasColumn('contacts', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('businesses', function (Blueprint $table): void {
            if (Schema::hasColumn('businesses', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
