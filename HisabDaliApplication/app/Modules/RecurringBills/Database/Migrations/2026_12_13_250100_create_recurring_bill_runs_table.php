<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M13.13 One run of a recurring bill: the bill of one due date (SRS R1
 * Part 7 §7.4, BR-M13.13-01 to -04). Added by hand.
 *
 * Made by App\Modules\RecurringBills\Support\BillScheduler (the 06:00 job)
 * once per due date: unique (recurring_bill_id, bill_date), so the same
 * month's bill is never made twice. The run keeps its own name, amount and
 * dates, so changing the template changes future runs only (BR-M13.13-04).
 *
 * Money is never written here, only remembered: a `payable` run posts an
 * `expense` (EX) voucher with the whole amount due to the party on 2010
 * (bill_voucher_id) and is paid with `supplier_payment` (SP) vouchers that
 * carry meta.recurring_bill_run_id; a `draft` run is paid by one `expense`
 * voucher (paid_voucher_id). paid_paisa and status are read again from the
 * posted vouchers (RecurringBills\Support\Bills::sync), so a reversal on
 * the voucher page opens the run again.
 *
 * Status: due → overdue (the day after last_date) → paid; skipped when the
 * owner says there is no bill this time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_bill_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('recurring_bill_id')->constrained('recurring_bills')->cascadeOnDelete();
            // Copied from the template when the run is made.
            $table->string('name', 80);
            $table->string('auto_create', 10);
            // The due date of the schedule (the bill's date) and the last date to pay (bill_date + due_after_days).
            $table->date('bill_date');
            $table->date('last_date');
            // First reminder day (last_date − remind_before_days).
            $table->date('remind_on');
            // Null for a variable bill until the amount is typed.
            $table->bigInteger('amount_paisa')->nullable();
            $table->bigInteger('paid_paisa')->default(0);
            $table->string('status', 10)->default('due');
            $table->date('paid_on')->nullable();
            // The EX voucher of a payable run (the bill on 2010), and the EX voucher that paid a draft run.
            $table->foreignUuid('bill_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('paid_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            // Reminder stand-in (M22.02 not built): when each reminder was given.
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('last_day_reminded_at')->nullable();
            $table->timestamp('overdue_at')->nullable();
            $table->timestamp('skipped_at')->nullable();
            $table->foreignUuid('skipped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('meta')->default('{}');
            $table->timestamps();

            $table->unique(['recurring_bill_id', 'bill_date']);
            $table->index(['business_id', 'status', 'last_date']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE recurring_bill_runs ADD CONSTRAINT recurring_bill_runs_status_check CHECK (status IN ('due', 'overdue', 'paid', 'skipped'))");
            DB::statement("ALTER TABLE recurring_bill_runs ADD CONSTRAINT recurring_bill_runs_auto_create_check CHECK (auto_create IN ('draft', 'payable'))");
            DB::statement('ALTER TABLE recurring_bill_runs ADD CONSTRAINT recurring_bill_runs_dates_check CHECK (last_date >= bill_date AND remind_on <= last_date)');
            DB::statement('ALTER TABLE recurring_bill_runs ADD CONSTRAINT recurring_bill_runs_money_check CHECK ((amount_paisa IS NULL OR amount_paisa > 0) AND paid_paisa >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_bill_runs');
    }
};
