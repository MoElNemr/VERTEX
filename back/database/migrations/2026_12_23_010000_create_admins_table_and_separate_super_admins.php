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
        if (! Schema::hasTable('admins')) {
            Schema::create('admins', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->string('avatar')->nullable();
                $table->json('notification_preferences')->nullable();
                $table->rememberToken();
                $table->timestamp('last_login_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('admin_audit_logs')) {
            try {
                Schema::table('admin_audit_logs', function (Blueprint $table): void {
                    $table->dropForeign(['admin_id']);
                });
            } catch (Throwable) {
                // Foreign key may already be dropped or named differently.
            }
        }

        if (Schema::hasTable('wallet_topup_requests')) {
            try {
                Schema::table('wallet_topup_requests', function (Blueprint $table): void {
                    $table->dropForeign(['reviewed_by']);
                });
            } catch (Throwable) {
                // Foreign key may already be dropped or named differently.
            }
        }

        if (Schema::hasColumn('users', 'is_super_admin')) {
            $legacyAdmins = DB::table('users')
                ->where('is_super_admin', true)
                ->orderBy('id')
                ->get();

            foreach ($legacyAdmins as $legacy) {
                $existingAdmin = DB::table('admins')->where('email', $legacy->email)->first();

                if ($existingAdmin) {
                    $newAdminId = (int) $existingAdmin->id;
                } else {
                    $newAdminId = (int) DB::table('admins')->insertGetId([
                        'name' => $legacy->name,
                        'email' => $legacy->email,
                        'password' => $legacy->password,
                        'avatar' => $legacy->avatar ?? null,
                        'notification_preferences' => $legacy->notification_preferences ?? null,
                        'remember_token' => $legacy->remember_token ?? null,
                        'last_login_at' => null,
                        'created_at' => $legacy->created_at ?? now(),
                        'updated_at' => $legacy->updated_at ?? now(),
                    ]);
                }

                $oldUserId = (int) $legacy->id;

                if (Schema::hasTable('personal_access_tokens')) {
                    DB::table('personal_access_tokens')
                        ->where('tokenable_type', 'App\\Models\\User')
                        ->where('tokenable_id', $oldUserId)
                        ->update([
                            'tokenable_type' => 'App\\Models\\Admin',
                            'tokenable_id' => $newAdminId,
                        ]);
                }

                if (Schema::hasTable('device_tokens')) {
                    DB::table('device_tokens')
                        ->where('tokenable_type', 'App\\Models\\User')
                        ->where('tokenable_id', $oldUserId)
                        ->update([
                            'tokenable_type' => 'App\\Models\\Admin',
                            'tokenable_id' => $newAdminId,
                        ]);
                }

                if (Schema::hasTable('app_notifications')) {
                    DB::table('app_notifications')
                        ->where('notifiable_type', 'App\\Models\\User')
                        ->where('notifiable_id', $oldUserId)
                        ->update([
                            'notifiable_type' => 'App\\Models\\Admin',
                            'notifiable_id' => $newAdminId,
                        ]);
                }

                if (Schema::hasTable('admin_audit_logs')) {
                    DB::table('admin_audit_logs')
                        ->where('admin_id', $oldUserId)
                        ->update(['admin_id' => $newAdminId]);
                }

                if (Schema::hasTable('wallet_topup_requests')) {
                    DB::table('wallet_topup_requests')
                        ->where('reviewed_by', $oldUserId)
                        ->update(['reviewed_by' => $newAdminId]);
                }

                $ownsBusinesses = Schema::hasTable('businesses')
                    && DB::table('businesses')->where('user_id', $oldUserId)->exists();

                if (! $ownsBusinesses) {
                    if (Schema::hasTable('subscriptions')) {
                        DB::table('subscriptions')->where('user_id', $oldUserId)->delete();
                    }

                    DB::table('users')->where('id', $oldUserId)->delete();
                }
            }
        }

        $adminIds = DB::table('admins')->pluck('id')->all();

        if (Schema::hasTable('wallet_topup_requests')) {
            if ($adminIds === []) {
                DB::table('wallet_topup_requests')->whereNotNull('reviewed_by')->update(['reviewed_by' => null]);
            } else {
                DB::table('wallet_topup_requests')
                    ->whereNotNull('reviewed_by')
                    ->whereNotIn('reviewed_by', $adminIds)
                    ->update(['reviewed_by' => null]);
            }

            Schema::table('wallet_topup_requests', function (Blueprint $table): void {
                $table->foreign('reviewed_by')->references('id')->on('admins')->nullOnDelete();
            });
        }

        if (Schema::hasTable('admin_audit_logs')) {
            if ($adminIds === []) {
                DB::table('admin_audit_logs')->delete();
            } else {
                DB::table('admin_audit_logs')->whereNotIn('admin_id', $adminIds)->delete();
            }

            Schema::table('admin_audit_logs', function (Blueprint $table): void {
                $table->foreign('admin_id')->references('id')->on('admins')->cascadeOnDelete();
            });
        }

        if (Schema::hasColumn('users', 'is_super_admin')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('is_super_admin');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('users', 'is_super_admin')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_super_admin')->default(false)->after('password');
            });
        }

        if (Schema::hasTable('admin_audit_logs')) {
            try {
                Schema::table('admin_audit_logs', function (Blueprint $table): void {
                    $table->dropForeign(['admin_id']);
                });
            } catch (Throwable) {
                // Ignore if missing.
            }
        }

        if (Schema::hasTable('wallet_topup_requests')) {
            try {
                Schema::table('wallet_topup_requests', function (Blueprint $table): void {
                    $table->dropForeign(['reviewed_by']);
                });
            } catch (Throwable) {
                // Ignore if missing.
            }
        }

        Schema::dropIfExists('admins');

        if (Schema::hasTable('admin_audit_logs')) {
            DB::table('admin_audit_logs')->delete();
            Schema::table('admin_audit_logs', function (Blueprint $table): void {
                $table->foreign('admin_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('wallet_topup_requests')) {
            DB::table('wallet_topup_requests')->whereNotNull('reviewed_by')->update(['reviewed_by' => null]);
            Schema::table('wallet_topup_requests', function (Blueprint $table): void {
                $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            });
        }
    }
};
