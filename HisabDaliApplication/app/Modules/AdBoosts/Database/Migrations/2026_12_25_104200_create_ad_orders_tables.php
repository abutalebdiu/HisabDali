<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.10, M80.11 What a poster buys for one ad, and how it was paid.
 *
 * ad_orders: the price is copied onto the order, so that a later change never
 * touches it. open → paid | cancelled; starts_at and ends_at say when what was
 * bought runs (an ad still being checked: once it is live); back_* what of the
 * money has to be given back when HisabDali itself ended the ad. An order
 * stays as a paper of money when its ad is gone.
 *
 * ad_order_payments: like ai_credit_payments (M32.07): sent by hand and
 * compared by an admin, or told by a payment company (M32.05). Added by hand
 * (batch 20).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // AO-26-000001, one series.
            $table->string('number', 20)->unique();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('ad_id')->nullable()->constrained('ads')->nullOnDelete();
            // For the receipt, once the ad is gone.
            $table->string('ad_title', 70);
            $table->string('ad_number', 20)->nullable();
            $table->string('feature', 20);
            $table->smallInteger('days')->nullable();
            // Which price it was: that of a category, a district, or the general one.
            $table->foreignUuid('price_category_id')->nullable()->constrained('ad_categories')->nullOnDelete();
            $table->string('price_district', 30)->nullable();
            $table->unsignedBigInteger('total_paisa');
            $table->string('state', 10)->default('open');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            // owner, expired, ad_gone.
            $table->string('cancel_reason', 10)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            // The poster was told that its days are over.
            $table->timestamp('told_over_at')->nullable();
            // due: an admin gives it back by hand; refund: it goes the way of online refunds (payment_refunds); done; waived with a reason.
            $table->string('back_state', 10)->nullable();
            // never (it never ran), refused (the ad was refused or taken down), banned.
            $table->string('back_why', 10)->nullable();
            $table->unsignedBigInteger('back_paisa')->nullable();
            $table->timestamp('back_at')->nullable();
            // The number of the transfer, or why nothing goes back.
            $table->string('back_note', 200)->nullable();
            $table->foreignUuid('back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('back_done_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['ad_id', 'feature']);
            $table->index(['state', 'created_at']);
            $table->index('back_state');
        });

        Schema::create('ad_order_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('ad_orders')->restrictOnDelete();
            $table->string('method', 10);
            // Encrypted; empty when a payment company told us.
            $table->text('sender_account')->nullable();
            $table->string('sender_last4', 4)->nullable();
            $table->string('txn_id', 100);
            $table->string('txn_id_claimed', 100)->nullable();
            $table->date('paid_on');
            $table->string('status', 10)->default('pending');
            $table->unsignedBigInteger('received_paisa')->nullable();
            $table->string('note', 200)->nullable();
            $table->string('reject_reason', 200)->nullable();
            $table->foreignUuid('online_payment_id')->nullable()->unique()->constrained('online_payments')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['method', 'txn_id']);
            $table->index(['status', 'created_at']);
            $table->index('order_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ad_orders ADD CONSTRAINT ad_orders_feature_check CHECK (feature IN ('extra', 'bump', 'top', 'urgent', 'highlight', 'spotlight') AND (feature IN ('extra', 'bump')) = (days IS NULL))");
            DB::statement('ALTER TABLE ad_orders ADD CONSTRAINT ad_orders_total_check CHECK (total_paisa > 0)');
            DB::statement("ALTER TABLE ad_orders ADD CONSTRAINT ad_orders_state_check CHECK (state IN ('open', 'paid', 'cancelled') AND (state = 'paid') = (paid_at IS NOT NULL) AND (state = 'cancelled') = (cancelled_at IS NOT NULL) AND (state = 'paid' OR starts_at IS NULL))");
            DB::statement("ALTER TABLE ad_orders ADD CONSTRAINT ad_orders_back_check CHECK (back_state IS NULL OR (back_state IN ('due', 'refund', 'done', 'waived') AND state = 'paid' AND back_paisa > 0 AND back_paisa <= total_paisa AND back_at IS NOT NULL))");
            DB::statement("ALTER TABLE ad_order_payments ADD CONSTRAINT ad_order_payments_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");
            DB::statement("ALTER TABLE ad_order_payments ADD CONSTRAINT ad_order_payments_method_check CHECK (method IN ('bkash', 'nagad', 'bank', 'card', 'test'))");
            DB::statement('ALTER TABLE ad_order_payments ADD CONSTRAINT ad_order_payments_sender_check CHECK (sender_last4 IS NOT NULL OR online_payment_id IS NOT NULL OR decided_at IS NOT NULL)');
            // One waiting payment of an order, whoever is faster.
            DB::statement("CREATE UNIQUE INDEX ad_order_payments_one_waiting ON ad_order_payments (order_id) WHERE status = 'pending'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_order_payments');
        Schema::dropIfExists('ad_orders');
    }
};
