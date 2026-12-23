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
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'is_suspended')) {
                $table->boolean('is_suspended')->default(false)->after('is_super_admin')->index();
            }
            if (! Schema::hasColumn('users', 'suspended_reason')) {
                $table->string('suspended_reason')->nullable()->after('is_suspended');
            }
        });

        Schema::table('businesses', function (Blueprint $table): void {
            if (! Schema::hasColumn('businesses', 'is_suspended')) {
                $table->boolean('is_suspended')->default(false)->after('name')->index();
            }
            if (! Schema::hasColumn('businesses', 'suspended_reason')) {
                $table->string('suspended_reason')->nullable()->after('is_suspended');
            }
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->string('status', 30)->default('trial')->change();
        });

        if (! Schema::hasTable('admin_audit_logs')) {
            Schema::create('admin_audit_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('admin_id')->constrained('users')->cascadeOnDelete();
                $table->string('action')->index();
                $table->string('target_type')->nullable();
                $table->unsignedBigInteger('target_id')->nullable();
                $table->string('summary');
                $table->json('metadata')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();

                $table->index(['target_type', 'target_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');

        Schema::table('businesses', function (Blueprint $table): void {
            $cols = [];
            if (Schema::hasColumn('businesses', 'suspended_reason')) {
                $cols[] = 'suspended_reason';
            }
            if (Schema::hasColumn('businesses', 'is_suspended')) {
                $cols[] = 'is_suspended';
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            $cols = [];
            if (Schema::hasColumn('users', 'suspended_reason')) {
                $cols[] = 'suspended_reason';
            }
            if (Schema::hasColumn('users', 'is_suspended')) {
                $cols[] = 'is_suspended';
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
