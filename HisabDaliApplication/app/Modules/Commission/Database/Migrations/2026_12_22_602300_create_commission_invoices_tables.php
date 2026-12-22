<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M18.12 One commission invoice per seller and month (CI-26-000001), with
 * the entries of the seller's ledger in it. The sums never change; what of
 * it is still unpaid is worked out again after every entry, the oldest
 * invoice paid first. Added by hand (batch 14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->string('number', 20)->unique();
            // The first day of its month.
            $table->date('period');
            $table->date('issued_on');
            $table->date('due_on');
            $table->unsignedInteger('orders')->default(0);
            $table->bigInteger('sales_paisa')->default(0);
            $table->bigInteger('commission_paisa')->default(0);
            $table->bigInteger('vat_paisa')->default(0);
            $table->bigInteger('tax_paisa')->default(0);
            $table->bigInteger('other_paisa')->default(0);
            // Below zero: more came back than was sold; it lowers what the seller owes.
            $table->bigInteger('total_paisa');
            $table->bigInteger('unpaid_paisa')->default(0);
            $table->timestamp('paid_at')->nullable();
            // Names, address and BIN as they were that day.
            $table->jsonb('issuer');
            $table->jsonb('seller');
            $table->timestamp('reminded_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'period']);
            $table->index(['unpaid_paisa', 'due_on']);
        });

        Schema::create('commission_invoice_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('commission_invoice_id')->constrained('commission_invoices')->restrictOnDelete();
            $table->foreignUuid('seller_ledger_entry_id')->unique()->constrained('seller_ledger_entries')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE commission_invoices ADD CONSTRAINT commission_invoices_total_check CHECK (total_paisa = commission_paisa + vat_paisa + tax_paisa + other_paisa)');
            DB::statement('ALTER TABLE commission_invoices ADD CONSTRAINT commission_invoices_unpaid_check CHECK (unpaid_paisa >= 0 AND unpaid_paisa <= greatest(total_paisa, 0))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_invoice_lines');
        Schema::dropIfExists('commission_invoices');
    }
};
