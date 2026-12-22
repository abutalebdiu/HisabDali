<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M18.06 What a payment company says went through (its statement or report,
 * put in as a file) against what we have written. A line with an entry of
 * ours points to it; the others need a note before the statement is closed.
 * Added by hand (batch 16).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateway_statements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('gateway', 20);
            $table->date('from_on');
            $table->date('to_on');
            $table->string('file_name', 200);
            $table->string('state', 8)->default('open');
            // Rows of the file that could not be read: [{row, why, text}].
            $table->jsonb('left_out');
            // The figures as they were when it was closed.
            $table->jsonb('sheet')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUuid('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['gateway', 'from_on', 'to_on']);
            $table->index('state');
        });

        Schema::create('gateway_statement_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('gateway_statement_id')->constrained('gateway_statements')->cascadeOnDelete();
            $table->unsignedInteger('row_no');
            $table->date('happened_on')->nullable();
            $table->string('txn', 100);
            $table->string('details', 300)->nullable();
            // Plus = came, minus = went out.
            $table->bigInteger('amount_paisa');
            $table->bigInteger('fee_paisa')->nullable();
            // payment, refund, payout; null = nothing of ours.
            $table->string('kind', 10)->nullable();
            // ok, amount (another sum), state (we do not have it as paid), twice (in the file two times), unknown.
            $table->string('result', 10);
            $table->bigInteger('ours_paisa')->nullable();
            $table->foreignUuid('online_payment_id')->nullable()->constrained('online_payments')->restrictOnDelete();
            $table->foreignUuid('payment_refund_id')->nullable()->constrained('payment_refunds')->restrictOnDelete();
            $table->foreignUuid('seller_payout_id')->nullable()->constrained('seller_payouts')->restrictOnDelete();
            $table->string('note', 300)->nullable();
            $table->foreignUuid('noted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['gateway_statement_id', 'row_no']);
            $table->index(['gateway_statement_id', 'result']);
            $table->index('txn');
            $table->index('online_payment_id');
            $table->index('payment_refund_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE gateway_statements ADD CONSTRAINT gateway_statements_check CHECK (from_on <= to_on AND state IN ('open', 'closed') AND (state = 'closed') = (closed_at IS NOT NULL) AND jsonb_typeof(left_out) = 'array')");
            DB::statement("ALTER TABLE gateway_statement_lines ADD CONSTRAINT gateway_statement_lines_check CHECK (result IN ('ok', 'amount', 'state', 'twice', 'unknown') AND (kind IS NULL OR kind IN ('payment', 'refund', 'payout')))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_statement_lines');
        Schema::dropIfExists('gateway_statements');
    }
};
