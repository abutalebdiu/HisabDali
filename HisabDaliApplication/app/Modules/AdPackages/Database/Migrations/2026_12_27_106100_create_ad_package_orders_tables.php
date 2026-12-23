<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.12 What a business buys, how it was paid, and the page of the shop.
 *
 * ad_package_orders: so many months of one package. What it gives and the
 * price of a month are copied onto the order, so that a later change by the
 * admin never touches months that were paid. open → paid | cancelled;
 * starts_at and ends_at: at once, or after what the business has already;
 * back_* what has to be given back when an admin takes it away. Built like
 * ad_orders (M80.11).
 *
 * ad_package_payments: like ad_order_payments.
 *
 * ad_shops: the words and the address of /ads/shop/{slug}. Added by hand
 * (batch 22).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_package_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // AP-26-000001, one series.
            $table->string('number', 20)->unique();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            // Who ordered it.
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('ad_package_id')->nullable()->constrained('ad_packages')->nullOnDelete();
            $table->string('name_bn', 60);
            $table->string('name_en', 60);
            $table->smallInteger('ads_more');
            $table->smallInteger('lift_hours')->nullable();
            $table->smallInteger('top_count');
            $table->boolean('has_stats');
            $table->boolean('has_shop_page');
            $table->foreignUuid('ad_category_id')->nullable()->constrained('ad_categories')->restrictOnDelete();
            $table->string('district', 30)->nullable();
            $table->smallInteger('months');
            $table->unsignedBigInteger('month_paisa');
            $table->unsignedBigInteger('total_paisa');
            $table->string('state', 10)->default('open');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            // owner, expired.
            $table->string('cancel_reason', 10)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            // The job carried the TOP places over from the months before.
            $table->timestamp('begun_at')->nullable();
            // Days before the end the last reminder was for; the business was told that it is over.
            $table->smallInteger('warned_days')->nullable();
            $table->timestamp('told_over_at')->nullable();
            // due: an admin gives it back by hand; refund: it goes the way of online refunds; done; waived with a reason.
            $table->string('back_state', 10)->nullable();
            // Why the package was taken away, for the business to read.
            $table->string('back_why', 200)->nullable();
            $table->unsignedBigInteger('back_paisa')->nullable();
            $table->timestamp('back_at')->nullable();
            // The number of the transfer, or why nothing goes back.
            $table->string('back_note', 200)->nullable();
            $table->foreignUuid('back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('back_done_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'created_at']);
            $table->index(['state', 'ends_at']);
            $table->index('back_state');
        });

        Schema::create('ad_package_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('ad_package_orders')->restrictOnDelete();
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

        Schema::create('ad_shops', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->unique()->constrained('businesses')->cascadeOnDelete();
            // Made once and never changed, so that a link that was given keeps working.
            $table->string('slug', 70)->unique();
            $table->string('about', 600)->nullable();
            // An admin took the words down, and why.
            $table->string('removed_reason', 200)->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ad_package_orders ADD CONSTRAINT ad_package_orders_total_check CHECK (months BETWEEN 1 AND 36 AND month_paisa > 0 AND total_paisa = month_paisa * months)');
            DB::statement("ALTER TABLE ad_package_orders ADD CONSTRAINT ad_package_orders_state_check CHECK (state IN ('open', 'paid', 'cancelled') AND (state = 'paid') = (paid_at IS NOT NULL) AND (state = 'cancelled') = (cancelled_at IS NOT NULL) AND (state = 'paid') = (starts_at IS NOT NULL) AND (starts_at IS NULL) = (ends_at IS NULL) AND (ends_at IS NULL OR ends_at > starts_at))");
            DB::statement("ALTER TABLE ad_package_orders ADD CONSTRAINT ad_package_orders_back_check CHECK (back_state IS NULL OR (back_state IN ('due', 'refund', 'done', 'waived') AND state = 'paid' AND back_paisa > 0 AND back_paisa <= total_paisa AND back_at IS NOT NULL))");
            // One order of a business waits for its money, whoever is faster.
            DB::statement("CREATE UNIQUE INDEX ad_package_orders_one_open ON ad_package_orders (business_id) WHERE state = 'open'");
            DB::statement("ALTER TABLE ad_package_payments ADD CONSTRAINT ad_package_payments_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");
            DB::statement("ALTER TABLE ad_package_payments ADD CONSTRAINT ad_package_payments_method_check CHECK (method IN ('bkash', 'nagad', 'bank', 'card', 'test'))");
            DB::statement('ALTER TABLE ad_package_payments ADD CONSTRAINT ad_package_payments_sender_check CHECK (sender_last4 IS NOT NULL OR online_payment_id IS NOT NULL OR decided_at IS NOT NULL)');
            DB::statement("CREATE UNIQUE INDEX ad_package_payments_one_waiting ON ad_package_payments (order_id) WHERE status = 'pending'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_shops');
        Schema::dropIfExists('ad_package_payments');
        Schema::dropIfExists('ad_package_orders');
    }
};
