<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M47.02 Invoices of a freelancer or an IT agency and the clients' money (batch 29).
 *
 *  free_invoices       one invoice in the client's currency (whole cents in
 *                      *_minor): a draft, issued (in the books, voucher
 *                      free_invoice, its number is the voucher's) or
 *                      cancelled; "paid" is worked out, never kept;
 *  free_invoice_lines  the work on it, and what it came from (milestones,
 *                      hours, renewals), so that nothing is billed twice;
 *  free_receipts       one step of the client's money, one voucher
 *                      (free_receipt) each: he pays, an advance is set
 *                      against an invoice, what was paid on an invoice
 *                      becomes an advance, money goes back to him;
 *  free_receipt_rows   what that step does to one invoice (paid on it) or
 *                      to one advance (lot = the receipt that brought it):
 *                      plus or minus, in the currency and in taka as booked.
 *
 * A step counts while its voucher stands. Written only by
 * App\Modules\FreeInvoices\Support.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('free_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained('free_projects');
            $table->foreignUuid('party_id')->constrained('parties');
            $table->string('state', 10)->default('draft'); // draft, issued, cancelled
            $table->char('currency', 3);
            // Taka for one unit on the day it was issued.
            $table->decimal('rate', 14, 4)->nullable();
            $table->bigInteger('subtotal_minor');
            $table->bigInteger('discount_minor')->default(0);
            $table->bigInteger('total_minor');
            $table->bigInteger('total_paisa')->nullable();
            $table->string('language', 2)->default('en');
            // Is the sum in taka printed on a foreign invoice too?
            $table->boolean('show_taka')->default(false);
            $table->string('note', 1000)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('due_on')->nullable();
            // Ticked by the person who sent it.
            $table->timestamp('sent_at')->nullable();
            $table->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'due_on']);
            $table->index(['business_id', 'party_id', 'state']);
            $table->index('project_id');
        });

        Schema::create('free_invoice_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('invoice_id')->constrained('free_invoices')->cascadeOnDelete();
            $table->unsignedSmallInteger('no');
            $table->string('words', 300);
            $table->decimal('qty', 12, 2);
            $table->bigInteger('price_minor');
            $table->bigInteger('amount_minor');
            $table->string('source', 10)->nullable(); // milestone, time, renewal
            $table->jsonb('source_ids')->nullable();
            $table->unique(['invoice_id', 'no']);
            $table->index('business_id');
        });

        Schema::create('free_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            // payment, use (of an advance), release (an invoice's money becomes an advance), refund
            $table->string('kind', 8);
            $table->date('day');
            // The project an advance is for.
            $table->foreignUuid('project_id')->nullable()->constrained('free_projects');
            $table->char('currency', 3);
            // Settled with the client, in his currency; the fees are part of it.
            $table->bigInteger('minor');
            $table->bigInteger('fee_minor')->default(0);      // kept by the marketplace
            $table->bigInteger('transfer_minor')->default(0); // cost of the transfer
            $table->decimal('rate', 14, 4)->nullable();
            // Taka that came to the account or, for a wallet, what its money is worth; and what a bank took as tax.
            $table->bigInteger('got_paisa')->default(0);
            $table->bigInteger('tax_paisa')->default(0);
            // Where to: one of the two. A wallet of App\Modules\FreeMoney (its table is made after this one).
            $table->uuid('wallet_id')->nullable()->index();
            $table->foreignUuid('account_id')->nullable()->constrained('accounts');
            // The bank's paper for foreign money.
            $table->string('certificate_no', 80)->nullable();
            $table->date('certificate_on')->nullable();
            $table->timestamp('certificate_got_at')->nullable();
            $table->foreignUuid('certificate_got_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
            $table->index(['business_id', 'party_id']);
            $table->index('project_id');
        });

        Schema::create('free_receipt_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('receipt_id')->constrained('free_receipts')->cascadeOnDelete();
            $table->foreignUuid('invoice_id')->nullable()->constrained('free_invoices');
            $table->foreignUuid('lot_id')->nullable()->constrained('free_receipts');
            $table->foreignUuid('project_id')->nullable()->constrained('free_projects');
            $table->bigInteger('minor');
            // What the books take off the invoice (1100) or put on the advance (2190).
            $table->bigInteger('paisa');
            // Money that really came (or went back), in taka of that day; 0 when it only moves inside the books.
            $table->bigInteger('value_paisa')->default(0);
            $table->index('receipt_id');
            $table->index('invoice_id');
            $table->index('lot_id');
            $table->index('project_id');
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE free_invoices ADD CONSTRAINT free_invoices_check CHECK (state IN ('draft', 'issued', 'cancelled') AND language IN ('bn', 'en') AND discount_minor >= 0 AND total_minor >= 0 AND total_minor = subtotal_minor - discount_minor AND (state <> 'issued' OR (voucher_id IS NOT NULL AND total_paisa > 0 AND total_minor > 0 AND rate > 0 AND issued_on IS NOT NULL)))");
            DB::statement("ALTER TABLE free_invoice_lines ADD CONSTRAINT free_invoice_lines_check CHECK (qty > 0 AND price_minor >= 0 AND amount_minor >= 0 AND (source IS NULL OR source IN ('milestone', 'time', 'renewal')))");
            DB::statement("ALTER TABLE free_receipts ADD CONSTRAINT free_receipts_check CHECK (kind IN ('payment', 'use', 'release', 'refund') AND minor > 0 AND fee_minor >= 0 AND transfer_minor >= 0 AND got_paisa >= 0 AND tax_paisa >= 0 AND NOT (wallet_id IS NOT NULL AND account_id IS NOT NULL))");
            DB::statement('ALTER TABLE free_receipt_rows ADD CONSTRAINT free_receipt_rows_check CHECK (((invoice_id IS NULL) <> (lot_id IS NULL)) AND minor <> 0 AND (minor > 0) = (paisa > 0))');
        }
    }

    public function down(): void
    {
        foreach (['free_receipt_rows', 'free_receipts', 'free_invoice_lines', 'free_invoices'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
