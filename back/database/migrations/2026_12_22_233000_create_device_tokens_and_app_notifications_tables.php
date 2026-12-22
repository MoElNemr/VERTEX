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
        Schema::create('device_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('token', 512)->unique();
            $table->enum('platform', ['android', 'ios', 'web'])->default('android');
            $table->string('device_name', 190)->nullable();
            $table->json('preferences')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('app_notifications', function (Blueprint $table): void {
            $table->id();
            $table->morphs('notifiable');
            $table->foreignId('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->string('type', 40);
            $table->string('title', 255);
            $table->text('body');
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->json('notification_preferences')->nullable()->after('free_ai_balance');
        });

        Schema::table('team_members', function (Blueprint $table): void {
            $table->json('notification_preferences')->nullable()->after('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('team_members', function (Blueprint $table): void {
            $table->dropColumn('notification_preferences');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('notification_preferences');
        });

        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('device_tokens');
    }
};
