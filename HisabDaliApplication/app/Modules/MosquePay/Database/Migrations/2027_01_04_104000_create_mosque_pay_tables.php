<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M48.03 Pay of the khatib, imam, muazzin and khadem of a mosque that keeps
 * it without M79. The people are parties of M10; what they are owed is read
 * from the ledger (2020), never kept here. Every sum is in paisa. Added by
 * hand (batch 30).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mosque_staff', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->string('post', 20);
            // Own words for the post, for instance "ইমাম ও খতিব".
            $table->string('post_words', 60)->nullable();
            $table->date('from_on');
            // The last day; null while the person is there.
            $table->date('until_on')->nullable();
            // Times before, when somebody left and came back: [{from, until}, ...].
            $table->jsonb('earlier')->default('[]');
            // Day of the month the pay is to be given; words on the page only.
            $table->unsignedSmallInteger('pay_day')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });

        // Pay of a month, from a day on.
        Schema::create('mosque_staff_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('staff_id')->constrained('mosque_staff')->cascadeOnDelete();
            $table->date('from_on');
            $table->bigInteger('monthly_paisa');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['staff_id', 'from_on']);
        });

        // The pay of one person for one month, with its voucher mosque_wage.
        Schema::create('mosque_wages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('staff_id')->constrained('mosque_staff')->restrictOnDelete();
            $table->char('month', 7);
            $table->unsignedSmallInteger('days');
            $table->unsignedSmallInteger('of_days');
            $table->bigInteger('pay_paisa');
            $table->bigInteger('add_paisa')->default(0);
            $table->string('add_words', 80)->nullable();
            $table->bigInteger('less_paisa')->default(0);
            $table->string('less_words', 80)->nullable();
            $table->bigInteger('total_paisa');
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            // Set with the reversal of its voucher; then the month can be written again.
            $table->timestamp('undone_at')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key', 'staff_id']);
            $table->index(['business_id', 'month']);
        });

        // People paid at one time, and what each got with its voucher mosque_wage_pay.
        Schema::create('mosque_pay_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('paid_on');
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignUuid('fund_id')->nullable()->constrained('funds')->restrictOnDelete();
            $table->string('reference', 60)->nullable();
            $table->string('note', 120)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'paid_on']);
        });

        Schema::create('mosque_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('run_id')->constrained('mosque_pay_runs')->cascadeOnDelete();
            $table->foreignUuid('staff_id')->constrained('mosque_staff')->restrictOnDelete();
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['run_id', 'staff_id']);
            $table->index('staff_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX mosque_wages_month_once ON mosque_wages (staff_id, month) WHERE undone_at IS NULL');
            DB::statement("ALTER TABLE mosque_staff ADD CONSTRAINT mosque_staff_post_check CHECK (post IN ('khatib', 'imam', 'muazzin', 'khadem', 'other') AND (until_on IS NULL OR until_on >= from_on) AND (pay_day IS NULL OR pay_day BETWEEN 1 AND 31))");
            DB::statement('ALTER TABLE mosque_staff_rates ADD CONSTRAINT mosque_staff_rates_check CHECK (monthly_paisa > 0)');
            DB::statement('ALTER TABLE mosque_wages ADD CONSTRAINT mosque_wages_sum_check CHECK (pay_paisa >= 0 AND add_paisa >= 0 AND less_paisa >= 0 AND total_paisa > 0 AND total_paisa = pay_paisa + add_paisa - less_paisa)');
            DB::statement('ALTER TABLE mosque_payments ADD CONSTRAINT mosque_payments_sum_check CHECK (amount_paisa > 0)');
        }
    }

    public function down(): void
    {
        foreach (['mosque_payments', 'mosque_pay_runs', 'mosque_wages', 'mosque_staff_rates', 'mosque_staff'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
