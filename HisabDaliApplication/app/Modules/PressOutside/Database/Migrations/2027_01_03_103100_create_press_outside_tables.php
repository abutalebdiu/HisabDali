<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M46.05 Printing work that is done outside: a paper for one supplier with
 * a row for each job, what came back and when, and the bills of suppliers.
 * What is owed is never kept here: it is read from the ledger (2010).
 * Added by hand (batch 29).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('press_outside_works', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('no');
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->date('day');
            // Wanted back on.
            $table->date('due_on')->nullable();
            $table->string('note', 300)->nullable();
            // out (something is still there), back, closed (the rest does not come), cancelled.
            $table->string('state', 10)->default('out');
            $table->string('end_reason', 200)->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->foreignUuid('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'no']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'due_on']);
            $table->index('party_id');
        });

        Schema::create('press_outside_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('work_id')->constrained('press_outside_works')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignUuid('job_id')->nullable()->constrained('press_jobs')->nullOnDelete();
            $table->foreignUuid('finish_id')->nullable()->constrained('press_finishes')->nullOnDelete();
            // The work in words, as it was called that day.
            $table->string('what', 120);
            $table->unsignedInteger('sent');
            // each, thousand, sum; null = no price agreed yet.
            $table->string('basis', 10)->nullable();
            $table->bigInteger('price_paisa')->nullable();
            $table->timestamps();
            $table->index(['work_id', 'line_no']);
            $table->index('job_id');
        });

        Schema::create('press_outside_backs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('work_id')->constrained('press_outside_works')->cascadeOnDelete();
            $table->foreignUuid('row_id')->constrained('press_outside_rows')->cascadeOnDelete();
            // The rows of one form belong together.
            $table->uuid('form_key');
            $table->date('day');
            $table->unsignedInteger('good')->default(0);
            $table->unsignedInteger('spoilt')->default(0);
            $table->string('note', 200)->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['row_id', 'form_key']);
            $table->index('work_id');
        });

        Schema::create('press_outside_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            // The number on the paper of the supplier.
            $table->string('bill_no', 40)->nullable();
            $table->date('day');
            $table->bigInteger('total_paisa');
            $table->bigInteger('paid_paisa')->default(0);
            $table->string('note', 200)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->string('state', 10)->default('done');
            $table->string('undo_reason', 250)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'party_id']);
        });

        Schema::create('press_outside_bill_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('press_outside_bills')->cascadeOnDelete();
            $table->foreignUuid('row_id')->constrained('press_outside_rows')->cascadeOnDelete();
            $table->bigInteger('amount_paisa');
            // False once the bill was taken back.
            $table->boolean('live')->default(true);
            $table->timestamps();
            $table->index('bill_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE press_outside_works ADD CONSTRAINT press_outside_works_state CHECK (state IN ('out', 'back', 'closed', 'cancelled'))");
            DB::statement("ALTER TABLE press_outside_rows ADD CONSTRAINT press_outside_rows_basis CHECK (basis IS NULL OR basis IN ('each', 'thousand', 'sum'))");
            DB::statement("ALTER TABLE press_outside_bills ADD CONSTRAINT press_outside_bills_state CHECK (state IN ('done', 'undone'))");
            // One row is billed once.
            DB::statement('CREATE UNIQUE INDEX press_outside_bill_rows_once ON press_outside_bill_rows (row_id) WHERE live');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('press_outside_bill_rows');
        Schema::dropIfExists('press_outside_bills');
        Schema::dropIfExists('press_outside_backs');
        Schema::dropIfExists('press_outside_rows');
        Schema::dropIfExists('press_outside_works');
    }
};
