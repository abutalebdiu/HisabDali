<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M45.05 Running bills of a contractor, the client's money, securities and
 * what clients take off (batch 28).
 *
 *  con_bills          one running bill of a project: what the contractor
 *                     claims, and what the client's engineer passed; only
 *                     the passed one has a voucher (con_bill);
 *  con_bill_lines     the work in it, on wish;
 *  con_securities     tender and performance money given, or a bank
 *                     guarantee, which is only written down;
 *  con_money_entries  each step of money after that: the client pays, an
 *                     advance, retention or security comes back or does not,
 *                     VAT or tax that was taken off is settled; one voucher
 *                     each;
 *  con_bill_payments  which bill an entry of the client's money pays;
 *  con_deductions     VAT and income tax taken off, with the client's paper.
 *
 * What is owed, held and taken off is read from the books; an entry counts
 * while its voucher stands. Written only by App\Modules\ConBills\Support.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('con_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('con_projects')->cascadeOnDelete();
            $table->unsignedSmallInteger('no');
            $table->boolean('is_final')->default(false);
            $table->date('billed_on');
            $table->date('from_day')->nullable();
            $table->date('to_day')->nullable();
            $table->string('state', 10)->default('draft'); // draft, sent, certified, cancelled
            // What was typed: "upto" all work so far, or "this" the work of this bill; the other follows from the bills before.
            $table->string('basis', 5)->default('this');
            $table->bigInteger('claim_paisa');
            $table->date('sent_on')->nullable();
            // What the engineer passed of this bill, and the day.
            $table->bigInteger('certified_paisa')->nullable();
            $table->date('certified_on')->nullable();
            $table->bigInteger('retention_paisa')->default(0);
            $table->bigInteger('advance_paisa')->default(0);
            $table->bigInteger('other_paisa')->default(0);
            $table->string('other_words', 150)->nullable();
            $table->string('client_ref', 80)->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->restrictOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'billed_on']);
        });

        Schema::create('con_bill_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('con_bills')->cascadeOnDelete();
            $table->unsignedSmallInteger('no');
            $table->string('what', 200);
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 30)->nullable();
            $table->bigInteger('rate_paisa');
            $table->bigInteger('amount_paisa');
            $table->unique(['bill_id', 'no']);
            $table->index('business_id');
        });

        Schema::create('con_securities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('con_projects')->cascadeOnDelete();
            $table->string('kind', 12); // tender, performance, other
            $table->string('form', 10); // money, guarantee
            $table->bigInteger('amount_paisa');
            $table->date('given_on');
            // Money: when it should come back; guarantee: its last day.
            $table->date('ends_on')->nullable();
            $table->string('bank', 100)->nullable();
            $table->string('number', 80)->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->restrictOnDelete();
            // Only for a guarantee: the paper came back or ended.
            $table->date('closed_on')->nullable();
            $table->string('closed_note', 200)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index('project_id');
            $table->index(['form', 'closed_on', 'ends_on']);
        });

        Schema::create('con_money_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Empty when VAT or tax of several projects is settled at once.
            $table->foreignUuid('project_id')->nullable()->constrained('con_projects')->cascadeOnDelete();
            $table->foreignUuid('security_id')->nullable()->constrained('con_securities')->restrictOnDelete();
            // bill, advance, retention, security, retention_lost, security_lost, vat_settled, tax_settled
            $table->string('kind', 16);
            $table->date('day');
            // The whole of it, and what of that is money.
            $table->bigInteger('amount_paisa');
            $table->bigInteger('cash_paisa')->default(0);
            $table->bigInteger('retention_paisa')->default(0);
            $table->bigInteger('other_paisa')->default(0);
            $table->string('other_words', 150)->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->restrictOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
            $table->index('project_id');
            $table->index('security_id');
        });

        Schema::create('con_bill_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('entry_id')->constrained('con_money_entries')->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('con_bills')->restrictOnDelete();
            $table->bigInteger('amount_paisa');
            $table->unique(['entry_id', 'bill_id']);
            $table->index('bill_id');
            $table->index('business_id');
        });

        Schema::create('con_deductions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('con_projects')->cascadeOnDelete();
            $table->foreignUuid('entry_id')->constrained('con_money_entries')->cascadeOnDelete();
            $table->string('kind', 3); // vat, tax
            $table->bigInteger('amount_paisa');
            // apart (1180, 1185) or cost (5996), as the accountant had decided on that day.
            $table->string('treat', 5);
            $table->string('paper_no', 80)->nullable();
            $table->date('paper_on')->nullable();
            $table->timestamp('paper_got_at')->nullable();
            $table->foreignUuid('paper_got_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('settled_entry_id')->nullable()->constrained('con_money_entries')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['entry_id', 'kind']);
            $table->index(['business_id', 'kind']);
            $table->index('project_id');
            $table->index('settled_entry_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            // Never two running bills with one number; a cancelled one gives its number free.
            DB::statement("CREATE UNIQUE INDEX con_bills_number ON con_bills (project_id, no) WHERE state <> 'cancelled'");
            DB::statement("ALTER TABLE con_bills ADD CONSTRAINT con_bills_state CHECK (state IN ('draft', 'sent', 'certified', 'cancelled'))");
            DB::statement("ALTER TABLE con_bills ADD CONSTRAINT con_bills_sums CHECK (claim_paisa > 0 AND (certified_paisa IS NULL OR certified_paisa > 0) AND retention_paisa >= 0 AND advance_paisa >= 0 AND other_paisa >= 0 AND basis IN ('this', 'upto'))");
            DB::statement("ALTER TABLE con_securities ADD CONSTRAINT con_securities_check CHECK (amount_paisa > 0 AND kind IN ('tender', 'performance', 'other') AND form IN ('money', 'guarantee'))");
            DB::statement("ALTER TABLE con_money_entries ADD CONSTRAINT con_money_entries_check CHECK (amount_paisa > 0 AND cash_paisa >= 0 AND retention_paisa >= 0 AND other_paisa >= 0 AND kind IN ('bill', 'advance', 'retention', 'security', 'retention_lost', 'security_lost', 'vat_settled', 'tax_settled'))");
            DB::statement('ALTER TABLE con_bill_payments ADD CONSTRAINT con_bill_payments_check CHECK (amount_paisa > 0)');
            DB::statement("ALTER TABLE con_deductions ADD CONSTRAINT con_deductions_check CHECK (amount_paisa > 0 AND kind IN ('vat', 'tax') AND treat IN ('apart', 'cost'))");
        }
    }

    public function down(): void
    {
        foreach (['con_deductions', 'con_bill_payments', 'con_money_entries', 'con_securities', 'con_bill_lines', 'con_bills'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
