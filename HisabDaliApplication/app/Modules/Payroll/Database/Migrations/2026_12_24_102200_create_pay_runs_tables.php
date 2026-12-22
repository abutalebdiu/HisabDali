<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M79.05, M79.07, M79.08 Bonuses, pay runs (the salary of a month, or one
 * bonus), a line for each employee and what was changed by hand. An approved
 * line keeps every figure as it was. Written only by
 * App\Modules\Payroll\Support\{Bonuses,PayRuns}. Added by hand (batch 19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_bonuses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('name', 80);
            // The day of the festival; length of service and pay are looked at on it.
            $table->date('day');
            // salary = goes with the salary of the month, own = a run of its own.
            $table->string('pay_with', 8);
            $table->char('month', 7);
            // percent_basic, percent_gross (hundredths of a percent) or fixed (paisa).
            $table->string('way', 14);
            $table->bigInteger('value');
            $table->boolean('for_all')->default(true);
            $table->jsonb('employee_ids')->default('[]');
            $table->unsignedSmallInteger('min_months')->default(0);
            // none = nothing before that many months, share = a part of it.
            $table->string('shorter', 8)->default('none');
            // For attendance: at most so many days away, and so many late.
            $table->unsignedSmallInteger('max_absent')->default(0);
            $table->unsignedSmallInteger('max_late')->default(0);
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'month']);
        });

        Schema::create('pay_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8);
            $table->char('month', 7);
            $table->foreignUuid('pay_bonus_id')->nullable()->constrained('pay_bonuses');
            $table->string('state', 10)->default('draft');
            // Goes up with every change, so nobody approves figures they have not seen.
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('people')->default(0);
            $table->bigInteger('gross_paisa')->default(0);
            $table->bigInteger('cut_paisa')->default(0);
            $table->bigInteger('advance_paisa')->default(0);
            $table->bigInteger('net_paisa')->default(0);
            $table->timestamp('worked_at')->nullable();
            // The day it stands on in the books, and how many entries it took.
            $table->date('entry_date')->nullable();
            $table->unsignedSmallInteger('entries')->default(0);
            foreach (['created', 'checked', 'approved', 'reversed'] as $who) {
                $table->foreignUuid($who.'_by')->nullable()->constrained('users')->nullOnDelete();
            }
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reverse_reason', 250)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'month', 'kind']);
        });

        Schema::create('pay_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('pay_run_id')->constrained('pay_runs')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            $table->foreignUuid('party_id')->constrained('parties');
            // As they were when it was worked out.
            $table->string('name', 100);
            $table->string('number', 20);
            $table->string('post', 60)->nullable();
            $table->string('pay_kind', 12)->nullable();
            // Days, leave, hours; what was typed; what the pay is made of; what to look at.
            $table->jsonb('facts')->default('{}');
            $table->jsonb('inputs')->default('{}');
            $table->jsonb('items')->default('[]');
            $table->jsonb('warnings')->default('[]');
            $table->bigInteger('gross_paisa')->default(0);
            $table->bigInteger('cut_paisa')->default(0);
            $table->bigInteger('advance_paisa')->default(0);
            $table->bigInteger('net_paisa')->default(0);
            $table->timestamp('sms_at')->nullable();
            $table->timestamps();

            $table->unique(['pay_run_id', 'employee_id']);
            $table->index(['business_id', 'employee_id']);
        });

        Schema::create('pay_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('pay_run_id')->constrained('pay_runs')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            // plus, minus, fine
            $table->string('kind', 8);
            $table->bigInteger('amount_paisa');
            $table->string('reason', 200);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->foreignUuid('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['pay_run_id', 'employee_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE pay_bonuses ADD CONSTRAINT pay_bonuses_lists_check CHECK (kind IN ('festival', 'attendance', 'performance', 'other') AND pay_with IN ('salary', 'own') AND way IN ('percent_basic', 'percent_gross', 'fixed') AND shorter IN ('none', 'share') AND value > 0)");
            DB::statement("ALTER TABLE pay_runs ADD CONSTRAINT pay_runs_lists_check CHECK (kind IN ('salary', 'bonus') AND state IN ('draft', 'checked', 'approved', 'reversed', 'dropped') AND (kind = 'bonus') = (pay_bonus_id IS NOT NULL))");
            DB::statement("ALTER TABLE pay_runs ADD CONSTRAINT pay_runs_month_check CHECK (month ~ '^20[0-9]{2}-(0[1-9]|1[0-2])$')");
            // One salary for a month and one run for a bonus, as long as it lives.
            DB::statement("CREATE UNIQUE INDEX pay_runs_one_salary ON pay_runs (business_id, month) WHERE kind = 'salary' AND state IN ('draft', 'checked', 'approved')");
            DB::statement("CREATE UNIQUE INDEX pay_runs_one_bonus ON pay_runs (pay_bonus_id) WHERE kind = 'bonus' AND state IN ('draft', 'checked', 'approved')");
            DB::statement('ALTER TABLE pay_lines ADD CONSTRAINT pay_lines_sum_check CHECK (gross_paisa >= 0 AND cut_paisa >= 0 AND advance_paisa >= 0 AND net_paisa >= 0 AND net_paisa = gross_paisa - cut_paisa - advance_paisa)');
            DB::statement("ALTER TABLE pay_changes ADD CONSTRAINT pay_changes_check CHECK (kind IN ('plus', 'minus', 'fine') AND amount_paisa > 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_changes');
        Schema::dropIfExists('pay_lines');
        Schema::dropIfExists('pay_runs');
        Schema::dropIfExists('pay_bonuses');
    }
};
