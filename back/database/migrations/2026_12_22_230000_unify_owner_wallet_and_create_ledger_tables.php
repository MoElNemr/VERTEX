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
        Schema::table('users', function (Blueprint $table): void {
            $table->decimal('wallet_balance', 12, 4)->default(0)->after('is_super_admin');
            $table->decimal('free_ai_balance', 12, 4)->default(0)->after('wallet_balance');
        });

        if (Schema::hasColumn('businesses', 'paid_ai_balance') && Schema::hasColumn('businesses', 'free_ai_balance')) {
            $totals = DB::table('businesses')
                ->selectRaw('user_id, COALESCE(SUM(paid_ai_balance), 0) as paid_sum, COALESCE(SUM(free_ai_balance), 0) as free_sum')
                ->whereNotNull('user_id')
                ->groupBy('user_id')
                ->get();

            foreach ($totals as $row) {
                DB::table('users')
                    ->where('id', $row->user_id)
                    ->update([
                        'wallet_balance' => round((float) $row->paid_sum, 4),
                        'free_ai_balance' => round((float) $row->free_sum, 4),
                    ]);
            }

            Schema::table('businesses', function (Blueprint $table): void {
                $table->dropColumn(['free_ai_balance', 'paid_ai_balance']);
            });
        }

        if (Schema::hasColumn('plans', 'included_ai_credit_egp')) {
            Schema::table('plans', function (Blueprint $table): void {
                $table->decimal('included_ai_credit_egp', 10, 2)->default(0.00)->change();
            });
        }

        Schema::create('wallet_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('direction', 10);
            $table->decimal('amount_egp', 12, 4);
            $table->decimal('balance_before', 12, 4);
            $table->decimal('balance_after', 12, 4);
            $table->string('reference_type', 120)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('description', 500)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'type']);
            $table->index(['reference_type', 'reference_id']);
        });

        Schema::create('wallet_topup_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('method', 30);
            $table->decimal('amount_egp', 10, 2);
            $table->string('sender_reference', 190);
            $table->string('receipt_path', 500);
            $table->string('status', 20)->default('pending');
            $table->text('admin_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallet_topup_requests');
        Schema::dropIfExists('wallet_transactions');

        if (! Schema::hasColumn('businesses', 'free_ai_balance')) {
            Schema::table('businesses', function (Blueprint $table): void {
                $table->decimal('free_ai_balance', 12, 4)->default(0)->after('order_webhook_url');
                $table->decimal('paid_ai_balance', 12, 4)->default(0)->after('free_ai_balance');
            });
        }

        if (Schema::hasColumn('plans', 'included_ai_credit_egp')) {
            Schema::table('plans', function (Blueprint $table): void {
                $table->decimal('included_ai_credit_egp', 12, 4)->default(50.0000)->change();
            });
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['wallet_balance', 'free_ai_balance']);
        });
    }
};
