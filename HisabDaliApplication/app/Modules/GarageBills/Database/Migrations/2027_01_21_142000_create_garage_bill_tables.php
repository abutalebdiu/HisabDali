<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M84.03 The bill of a job card (one ordinary sale) with what each line came
 * to, and parts that were bought at another shop for a job. Money is never
 * kept here but in the vouchers; the sums of the lines are what the mechanics'
 * commission is counted from. Added by hand (batch 47).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garage_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('job_id')->constrained('garage_jobs')->cascadeOnDelete();
            // The sale; null = nothing to pay and nothing out of the stock.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            // open | reversed
            $table->string('state', 10)->default('open');
            $table->date('given_on');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reversed_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'given_on']);
            $table->index('job_id');
        });

        // One that stands for one job.
        DB::statement("CREATE UNIQUE INDEX garage_bills_one ON garage_bills (job_id) WHERE state = 'open'");

        Schema::create('garage_bill_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('garage_bills')->cascadeOnDelete();
            $table->foreignUuid('job_line_id')->nullable()->constrained('garage_job_lines')->nullOnDelete();
            $table->unsignedSmallInteger('line_no');
            // labour | part | outside
            $table->string('kind', 10);
            $table->string('name', 160);
            $table->decimal('qty', 14, 3);
            $table->bigInteger('rate_paisa');
            // Of the customer, after discount, without VAT.
            $table->bigInteger('net_paisa');
            // Under warranty or as a kindness: not charged.
            $table->boolean('free')->default(false);
            $table->timestamps();

            $table->unique(['bill_id', 'line_no']);
            $table->index('job_line_id');
        });

        Schema::create('garage_outside_parts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('job_id')->constrained('garage_jobs')->cascadeOnDelete();
            $table->foreignUuid('job_line_id')->nullable()->constrained('garage_job_lines')->nullOnDelete();
            // The shop: a supplier, or only its name when it was paid at once.
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('shop', 120)->nullable();
            $table->string('name', 160);
            $table->decimal('qty', 14, 3);
            // For all of them together, what the garage paid or owes.
            $table->bigInteger('cost_paisa');
            $table->date('day');
            // Out of which money; null = owed.
            $table->foreignUuid('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            // The parts of one job on one form share a voucher.
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            // stands | undone
            $table->string('state', 10)->default('stands');
            $table->string('undo_reason', 200)->nullable();
            $table->timestampTz('undone_at')->nullable();
            $table->uuid('form_key');
            $table->unsignedSmallInteger('row_no')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key', 'row_no']);
            $table->index(['job_id', 'state']);
            $table->index('voucher_id');
            $table->index('job_line_id');
            $table->index(['business_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('garage_outside_parts');
        Schema::dropIfExists('garage_bill_lines');
        Schema::dropIfExists('garage_bills');
    }
};
