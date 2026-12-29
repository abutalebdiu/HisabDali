<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M74.04 Pay of the teachers of a coaching centre: what each gets for a class
 * or for each student a month, what was reckoned for a month, and the money
 * given. What somebody is owed is read from the ledger (2020), never kept
 * here. No student is named: only how many. Every sum is in paisa. The rates
 * come from "php artisan hisab:crud edu_pay_rates", the rest is by hand (batch 44).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edu_pay_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('teacher_id')->constrained('edu_teachers')->cascadeOnDelete();
            $table->string('kind', 10);
            // Null: every batch he teaches.
            $table->foreignUuid('group_id')->nullable()->constrained('edu_groups')->cascadeOnDelete();
            // 0: nothing from that day on.
            $table->bigInteger('amount_paisa');
            $table->date('starts_on');
            $table->string('note', 120)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::statement("alter table edu_pay_rates add constraint edu_pay_rates_kind check (kind in ('lesson', 'student') and amount_paisa >= 0 and (kind = 'lesson' or extract(day from starts_on) = 1))");
        // One rate for a batch and a day: by the class or by the student, never both.
        DB::statement('create unique index edu_pay_rates_once on edu_pay_rates (teacher_id, group_id, starts_on) nulls not distinct');

        // What a teacher earned in a month, with its voucher coaching_pay. A month can have a second one for what came later.
        Schema::create('edu_pay_slips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('teacher_id')->constrained('edu_teachers')->restrictOnDelete();
            $table->char('month', 7);
            // Classes until this day are in it.
            $table->date('until_on');
            $table->bigInteger('lines_paisa');
            $table->bigInteger('more_paisa')->default(0);
            $table->string('more_why', 20)->nullable();
            $table->bigInteger('less_paisa')->default(0);
            $table->string('less_why', 20)->nullable();
            $table->bigInteger('total_paisa');
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            // Set with the reversal of its voucher; then the same can be reckoned again.
            $table->timestamp('undone_at')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key', 'teacher_id']);
            $table->index(['business_id', 'month']);
            $table->index(['teacher_id', 'month']);
        });
        DB::statement('alter table edu_pay_slips add constraint edu_pay_slips_sums check (total_paisa > 0 and total_paisa = lines_paisa + more_paisa - less_paisa and more_paisa >= 0 and less_paisa >= 0)');

        // One row for a class that was held; for a batch paid by the student one row with how many.
        Schema::create('edu_pay_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('slip_id')->constrained('edu_pay_slips')->cascadeOnDelete();
            $table->foreignUuid('group_id')->constrained('edu_groups')->restrictOnDelete();
            $table->foreignUuid('rate_id')->constrained('edu_pay_rates')->restrictOnDelete();
            $table->string('kind', 10);
            // The class (edu_sessions of EduDays): no foreign key, a slip taken back must not hold it.
            $table->uuid('session_id')->nullable();
            $table->unsignedInteger('n');
            $table->bigInteger('rate_paisa');
            $table->bigInteger('sum_paisa');
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'kind']);
            $table->index('rate_id');
        });
        DB::statement("alter table edu_pay_lines add constraint edu_pay_lines_kind check ((kind = 'lesson' and session_id is not null and n = 1) or (kind = 'student' and session_id is null and n > 0))");
        // No class is reckoned twice.
        DB::statement('create unique index edu_pay_lines_session on edu_pay_lines (session_id) where undone_at is null and session_id is not null');

        Schema::create('edu_pay_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('teacher_id')->constrained('edu_teachers')->restrictOnDelete();
            $table->date('paid_on');
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->bigInteger('amount_paisa');
            $table->string('reference', 60)->nullable();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            // The same for all who were paid with one form.
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key', 'teacher_id']);
            $table->index(['business_id', 'paid_on']);
        });
        DB::statement('alter table edu_pay_payments add constraint edu_pay_payments_sum check (amount_paisa > 0)');
    }

    public function down(): void
    {
        foreach (['edu_pay_payments', 'edu_pay_lines', 'edu_pay_slips', 'edu_pay_rates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
