<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M18.03 Payment gateways the admin has set up (keys of the merchant account
 * encrypted), each try of a buyer to pay an order online, and everything a
 * gateway told us about it (only added to). Added by hand (batch 15).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 20)->unique();
            $table->boolean('enabled')->default(false);
            $table->boolean('sandbox')->default(true);
            $table->text('credentials')->nullable();
            // The agreement: its number and date, and that the provider keeps the money until HisabDali says the buyer has the goods.
            $table->string('agreement_no', 100)->nullable();
            $table->date('agreement_on')->nullable();
            $table->boolean('holds_money')->default(false);
            $table->bigInteger('min_paisa')->default(1000);
            $table->bigInteger('max_paisa')->default(0);
            $table->unsignedInteger('fee_bp')->default(0);
            $table->boolean('seller_pays_fee')->default(false);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('online_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 30)->unique();
            $table->foreignUuid('shop_order_id')->constrained('shop_orders')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('gateway', 20);
            $table->boolean('sandbox')->default(false);
            $table->string('state', 12)->default('started');
            $table->bigInteger('amount_paisa');
            // seller order id => what of it is for that part, paisa.
            $table->jsonb('parts');
            $table->string('gateway_ref', 150)->nullable();
            $table->string('txn_id', 100)->nullable();
            $table->bigInteger('received_paisa')->nullable();
            $table->string('problem', 40)->nullable();
            $table->text('pay_url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_note', 300)->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'txn_id']);
            $table->index(['gateway', 'gateway_ref']);
            $table->index(['state', 'created_at']);
            $table->index('shop_order_id');
        });

        Schema::create('online_payment_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('online_payment_id')->constrained('online_payments')->restrictOnDelete();
            // start, back (the buyer's browser), notify (the gateway itself), check (we asked), decided (an admin).
            $table->string('source', 10);
            $table->string('outcome', 12)->nullable();
            $table->jsonb('data');
            $table->timestamp('created_at');

            $table->index(['online_payment_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payment_gateways ADD CONSTRAINT payment_gateways_figures_check CHECK (min_paisa >= 0 AND max_paisa >= 0 AND fee_bp <= 10000)");
            DB::statement("ALTER TABLE online_payments ADD CONSTRAINT online_payments_state_check CHECK (state IN ('started', 'waiting', 'paid', 'review', 'failed', 'cancelled', 'expired'))");
            DB::statement("ALTER TABLE online_payments ADD CONSTRAINT online_payments_amount_check CHECK (amount_paisa > 0 AND jsonb_typeof(parts) = 'object')");
            DB::statement("ALTER TABLE online_payments ADD CONSTRAINT online_payments_paid_check CHECK (state <> 'paid' OR (paid_at IS NOT NULL AND txn_id IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payment_events');
        Schema::dropIfExists('online_payments');
        Schema::dropIfExists('payment_gateways');
    }
};
