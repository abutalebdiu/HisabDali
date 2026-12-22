<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M79.09 Money paid to employees of what they are owed (account 2020), and
 * which salary sheets each payment was for. Written only by
 * App\Modules\StaffMoney\Support\StaffPayments. Added by hand (batch 19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            $table->foreignUuid('party_id')->constrained('parties');
            // SP-0001 in this business.
            $table->string('number', 20);
            // The form it came from: many people in one go, and the same press twice is one payment.
            $table->uuid('form_key');
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('account_id')->constrained('accounts');
            $table->date('paid_on');
            // Transaction number of the bank or wallet.
            $table->string('reference', 60)->nullable();
            $table->string('note', 200)->nullable();
            $table->string('state', 10)->default('done');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->string('undone_reason', 250)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'number']);
            $table->unique(['business_id', 'form_key', 'employee_id']);
            $table->index(['business_id', 'paid_on']);
            $table->index(['employee_id', 'paid_on']);
        });

        Schema::create('staff_payment_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('staff_payment_id')->constrained('staff_payments')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            // The salary sheet of payroll (M79.05).
            $table->uuid('run_id');
            $table->bigInteger('amount_paisa');
            $table->timestamp('created_at');

            $table->unique(['staff_payment_id', 'run_id']);
            $table->index(['business_id', 'run_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE staff_payments ADD CONSTRAINT staff_payments_check CHECK (amount_paisa > 0 AND state IN ('done', 'undone'))");
            DB::statement('ALTER TABLE staff_payment_runs ADD CONSTRAINT staff_payment_runs_check CHECK (amount_paisa > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_payment_runs');
        Schema::dropIfExists('staff_payments');
    }
};
