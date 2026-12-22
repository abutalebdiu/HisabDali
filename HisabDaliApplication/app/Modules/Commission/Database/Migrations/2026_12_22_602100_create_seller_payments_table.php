<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M18.09 Money a seller paid HisabDali for commission, checked by hand like
 * the payments of the monthly fee (invoice_payments): the sender account
 * encrypted with its last 4 digits in clear, one transaction ID per method,
 * one waiting payment per seller. Added by hand (batch 14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->string('method', 10);
            $table->text('sender_account')->nullable();
            $table->string('sender_last4', 4)->nullable();
            $table->string('txn_id', 30);
            // When the admin typed the ID from the provider's statement, the seller's one is kept here.
            $table->string('txn_id_claimed', 30)->nullable();
            $table->bigInteger('amount_paid_paisa');
            $table->date('paid_on');
            $table->string('screenshot_path', 255)->nullable();
            $table->string('status', 10)->default('pending');
            $table->bigInteger('amount_received_paisa')->nullable();
            $table->string('decision_note', 200)->nullable();
            $table->uuid('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            // seller (sent from the panel) or admin (money already received, written down by the admin).
            $table->string('source', 10)->default('seller');
            // The seller wrote it as an expense in their own books.
            $table->foreignUuid('expense_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(['method', 'txn_id']);
            $table->index(['status', 'created_at']);
            $table->index(['business_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE seller_payments ADD CONSTRAINT seller_payments_method_check CHECK (method IN ('bkash', 'nagad', 'bank', 'cash'))");
            DB::statement("ALTER TABLE seller_payments ADD CONSTRAINT seller_payments_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");
            DB::statement('ALTER TABLE seller_payments ADD CONSTRAINT seller_payments_amount_check CHECK (amount_paid_paisa > 0)');
            DB::statement("ALTER TABLE seller_payments ADD CONSTRAINT seller_payments_decision_check CHECK ((status <> 'rejected' OR decision_note IS NOT NULL) AND (status <> 'approved' OR amount_received_paisa > 0))");
            DB::statement("CREATE UNIQUE INDEX seller_payments_one_open ON seller_payments (business_id) WHERE status = 'pending'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_payments');
    }
};
