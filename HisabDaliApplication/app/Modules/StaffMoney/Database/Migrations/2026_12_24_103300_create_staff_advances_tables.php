<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M79.06 Advances and loans to employees (account 1110), what came back of
 * each (from the salary or in money) and changes of the plan. What is left
 * is always worked out: amount less the live entries. Written only by
 * App\Modules\StaffMoney\Support\Advances. Added by hand (batch 19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_advances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            $table->foreignUuid('party_id')->constrained('parties');
            // SA-0001 in this business.
            $table->string('number', 20);
            // asked, refused, withdrawn, given, cancelled.
            $table->string('state', 10);
            // money = paid out here; before = stood on 1110 already (opening balance) and only got a plan here.
            $table->string('source', 10)->default('money');
            $table->bigInteger('amount_paisa');
            $table->bigInteger('instalment_paisa');
            // The first salary it is taken from: 2026-12.
            $table->string('first_month', 7);
            // Encrypted (App\Support\Security\EncryptsSensitive).
            $table->text('reason_enc')->nullable();
            $table->boolean('by_self')->default(false);
            $table->date('given_on')->nullable();
            $table->foreignUuid('account_id')->nullable()->constrained('accounts');
            // The form it came from: the same press twice is one advance.
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 200)->nullable();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'number']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state']);
            $table->index(['employee_id', 'state']);
        });

        Schema::create('staff_advance_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('staff_advance_id')->constrained('staff_advances');
            $table->foreignUuid('employee_id')->constrained('employees');
            // salary = taken off a salary (posted by payroll); money = paid back (posted here).
            $table->string('kind', 10);
            $table->bigInteger('amount_paisa');
            $table->string('month', 7)->nullable();
            // The salary sheet of payroll (M79.05).
            $table->uuid('run_id')->nullable();
            $table->date('day');
            $table->foreignUuid('account_id')->nullable()->constrained('accounts');
            $table->uuid('form_key')->nullable();
            $table->boolean('live')->default(true);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->string('undone_reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['staff_advance_id', 'live']);
            $table->index(['business_id', 'run_id']);
        });

        Schema::create('staff_advance_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('staff_advance_id')->constrained('staff_advances')->cascadeOnDelete();
            // put_off (nothing in that month) or instalment.
            $table->string('kind', 10);
            $table->string('month', 7)->nullable();
            $table->bigInteger('old_paisa')->nullable();
            $table->bigInteger('new_paisa')->nullable();
            $table->string('reason', 200);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['staff_advance_id', 'kind', 'month']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE staff_advances ADD CONSTRAINT staff_advances_state_check CHECK (state IN ('asked', 'refused', 'withdrawn', 'given', 'cancelled') AND source IN ('money', 'before'))");
            DB::statement("ALTER TABLE staff_advances ADD CONSTRAINT staff_advances_money_check CHECK (amount_paisa > 0 AND instalment_paisa > 0 AND instalment_paisa <= amount_paisa AND first_month ~ '^20[0-9]{2}-(0[1-9]|1[0-2])$' AND (state <> 'given' OR given_on IS NOT NULL) AND (state <> 'given' OR source = 'before' OR account_id IS NOT NULL))");
            DB::statement("ALTER TABLE staff_advance_entries ADD CONSTRAINT staff_advance_entries_check CHECK (amount_paisa > 0 AND ((kind = 'salary' AND run_id IS NOT NULL AND month IS NOT NULL) OR (kind = 'money' AND account_id IS NOT NULL)))");
            DB::statement('CREATE UNIQUE INDEX staff_advance_entries_one_run ON staff_advance_entries (staff_advance_id, run_id) WHERE live AND run_id IS NOT NULL');
            DB::statement("ALTER TABLE staff_advance_changes ADD CONSTRAINT staff_advance_changes_check CHECK ((kind = 'put_off' AND month IS NOT NULL) OR (kind = 'instalment' AND new_paisa > 0))");
            DB::statement("CREATE UNIQUE INDEX staff_advance_changes_one_month ON staff_advance_changes (staff_advance_id, month) WHERE kind = 'put_off'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_advance_changes');
        Schema::dropIfExists('staff_advance_entries');
        Schema::dropIfExists('staff_advances');
    }
};
