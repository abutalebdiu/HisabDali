<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M81.11 What of a booking stands in the provider's own books: the job card
 * (one for each provider that had the booking), and for each bill, fee,
 * payment and let-off the voucher that was written, or why there is none.
 * Written only by App\Modules\ServiceBooks\Support\JobBooks; sums are always
 * read from the ledger. Added by hand (batch 23).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_job_books', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            // The job card: an operation of the type job_card (JC-…).
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->nullOnDelete();
            // As the job card stands: planned, active, completed, cancelled.
            $table->string('state', 10)->default('planned');
            // What the owner chose when it could not be written: parts not out of the stock; with today's day because the real one is closed.
            $table->boolean('without_stock')->default(false);
            $table->boolean('today')->default(false);
            $table->timestamps();

            $table->unique(['service_booking_id', 'business_id']);
            $table->index(['business_id', 'state']);
        });

        Schema::create('service_book_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_job_book_id')->constrained('service_job_books')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // sale: the bill; fee: HisabDali's fee in it; payment: money taken; let_off.
            $table->string('kind', 8);
            $table->foreignUuid('service_bill_id')->constrained('service_bills')->cascadeOnDelete();
            $table->foreignUuid('service_bill_payment_id')->nullable()->constrained('service_bill_payments')->cascadeOnDelete();
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            // waiting, written, problem, off (the business writes by itself), nothing (no money in it), undone (taken back with the payment), taken_out (its voucher was reversed by hand).
            $table->string('state', 10)->default('waiting');
            // stock, period, account, closed, differs, refused, error; and the words of the refusal.
            $table->string('problem', 10)->nullable();
            $table->string('note', 250)->nullable();
            $table->smallInteger('tries')->default(0);
            $table->timestamp('next_try_at')->nullable();
            $table->timestamps();

            $table->index('service_job_book_id');
            $table->index('service_bill_id');
            $table->index('voucher_id');
            $table->index(['business_id', 'state']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_job_books ADD CONSTRAINT service_job_books_state_check CHECK (state IN ('planned', 'active', 'completed', 'cancelled'))");
            DB::statement("ALTER TABLE service_book_entries ADD CONSTRAINT service_book_entries_check CHECK (kind IN ('sale', 'fee', 'payment', 'let_off') AND state IN ('waiting', 'written', 'problem', 'off', 'nothing', 'undone', 'taken_out') AND (kind = 'payment') = (service_bill_payment_id IS NOT NULL) AND amount_paisa >= 0 AND (state <> 'problem' OR problem IS NOT NULL))");
            DB::statement("CREATE UNIQUE INDEX service_book_entries_bill_once ON service_book_entries (service_bill_id, kind) WHERE kind IN ('sale', 'fee')");
            DB::statement('CREATE UNIQUE INDEX service_book_entries_payment_once ON service_book_entries (service_bill_payment_id) WHERE service_bill_payment_id IS NOT NULL');
            // What the job of every minute looks for.
            DB::statement("CREATE INDEX service_job_books_open ON service_job_books (service_booking_id) WHERE state IN ('planned', 'active')");
            DB::statement('CREATE INDEX service_bookings_done ON service_bookings (done_at) WHERE done_at IS NOT NULL');
            DB::statement('CREATE INDEX service_bills_issued ON service_bills (issued_at)');
            DB::statement('CREATE INDEX service_bill_payments_taken ON service_bill_payments (taken_at)');
            DB::statement('CREATE INDEX service_bill_payments_undone ON service_bill_payments (undone_at) WHERE undone_at IS NOT NULL');
            DB::statement("CREATE INDEX service_book_entries_again ON service_book_entries (next_try_at) WHERE state IN ('waiting', 'problem')");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (['service_bookings_done', 'service_bills_issued', 'service_bill_payments_taken', 'service_bill_payments_undone'] as $index) {
                DB::statement("DROP INDEX IF EXISTS {$index}");
            }
        }

        Schema::dropIfExists('service_book_entries');
        Schema::dropIfExists('service_job_books');
    }
};
