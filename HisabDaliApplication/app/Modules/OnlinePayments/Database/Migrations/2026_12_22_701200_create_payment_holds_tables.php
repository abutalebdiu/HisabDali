<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M18.04 The money of one seller's part of an order paid online: held by the
 * licensed provider until the buyer has the goods, then sent to the seller
 * less HisabDali's commission; and what has to go back to buyers. HisabDali
 * itself holds nothing. Added by hand (batch 15).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_holds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignUuid('seller_order_id')->unique()->constrained('seller_orders')->restrictOnDelete();
            $table->foreignUuid('online_payment_id')->constrained('online_payments')->restrictOnDelete();
            $table->string('state', 10)->default('held');
            $table->bigInteger('amount_paisa');
            // What went, or must go, back to the buyer out of it.
            $table->bigInteger('refund_paisa')->default(0);
            // The gateway's fee when the seller bears it.
            $table->bigInteger('fee_paisa')->default(0);
            // Written when it is sent: commission, VAT and tax HisabDali kept, and what the seller got.
            $table->bigInteger('withheld_paisa')->default(0);
            $table->bigInteger('released_paisa')->default(0);
            $table->timestamp('release_from')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->date('sent_on')->nullable();
            $table->string('reference', 100)->nullable();
            $table->foreignUuid('released_by')->nullable()->constrained('users')->nullOnDelete();
            // The seller's own entries about it: into their account, and the commission as an expense.
            $table->foreignUuid('transfer_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('expense_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'state']);
            $table->index(['state', 'release_from']);
        });

        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('online_payment_id')->constrained('online_payments')->restrictOnDelete();
            $table->foreignUuid('seller_order_id')->nullable()->constrained('seller_orders')->restrictOnDelete();
            $table->bigInteger('amount_paisa');
            $table->string('reason', 12);
            $table->string('state', 8)->default('due');
            $table->timestamp('due_by');
            $table->string('reference', 100)->nullable();
            $table->date('sent_on')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignUuid('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['state', 'due_by']);
            $table->index('seller_order_id');
            $table->index('online_payment_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payment_holds ADD CONSTRAINT payment_holds_state_check CHECK (state IN ('held', 'released', 'closed'))");
            DB::statement('ALTER TABLE payment_holds ADD CONSTRAINT payment_holds_figures_check CHECK (amount_paisa > 0 AND refund_paisa BETWEEN 0 AND amount_paisa AND fee_paisa >= 0 AND withheld_paisa >= 0 AND released_paisa >= 0 AND refund_paisa + withheld_paisa + released_paisa <= amount_paisa)');
            DB::statement("ALTER TABLE payment_holds ADD CONSTRAINT payment_holds_released_check CHECK ((state = 'released') = (released_at IS NOT NULL))");
            DB::statement("ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_check CHECK (amount_paisa > 0 AND state IN ('due', 'done') AND (state = 'done') = (done_at IS NOT NULL) AND reason IN ('called_off', 'came_back', 'less', 'returned', 'late', 'double', 'refused'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payment_holds');
    }
};
