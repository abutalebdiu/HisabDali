<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M77.03 Referring doctors of a diagnostic centre (batch 45).
 *
 * diag_referrers: a doctor whose name can stand on a bill; the person and the
 *   mobile are his party (M10).
 * diag_referrer_rates: what was agreed, from a day on: for one doctor or all,
 *   one test, one group or all; percent of what was paid for the test, or taka.
 * diag_referrals: one reckoning for one doctor; its voucher (referral_fee)
 *   says what he is owed. diag_referral_lines: a test of a bill in it, and
 *   what comes off again when that test was dropped later (kind back).
 * diag_referral_pays: money given to him (voucher referral_fee_pay).
 *
 * Written only by App\Modules\DiagReferrers\Support\{Referrers, ReferralRates,
 * Referrals}. No patient and no name of a test is kept here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diag_referrers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            // As it stands on a bill.
            $table->string('name', 100);
            // active, off
            $table->string('state', 6)->default('active');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });

        Schema::create('diag_referrer_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Empty: every doctor without one of his own.
            $table->foreignUuid('referrer_id')->nullable()->constrained('diag_referrers')->cascadeOnDelete();
            // One test, or one group of tests, or both empty: all tests.
            $table->foreignUuid('test_id')->nullable()->constrained('diag_tests')->cascadeOnDelete();
            $table->string('test_kind', 12)->nullable();
            // One of the two: hundredths of a percent, or paisa for each test.
            $table->unsignedInteger('permyriad')->nullable();
            $table->bigInteger('each_paisa')->nullable();
            $table->date('starts_on');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'starts_on']);
        });

        Schema::create('diag_referrals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('referrer_id')->constrained('diag_referrers');
            $table->date('from_day');
            $table->date('until_day');
            $table->bigInteger('total_paisa');
            // owed, undone
            $table->string('state', 6)->default('owed');
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->cascadeOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'referrer_id']);
            $table->index('voucher_id');
        });

        Schema::create('diag_referral_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('referral_id')->constrained('diag_referrals')->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('diag_bills')->cascadeOnDelete();
            $table->foreignUuid('bill_line_id')->constrained('diag_bill_lines')->cascadeOnDelete();
            // fee; back = comes off a fee that was reckoned before, more = is added to one
            $table->string('kind', 4);
            // What was paid for the test after the discount, and the rate, as they were.
            $table->bigInteger('base_paisa');
            $table->unsignedInteger('permyriad')->nullable();
            $table->bigInteger('each_paisa')->nullable();
            $table->bigInteger('fee_paisa');
            // False once its reckoning was taken back.
            $table->boolean('stands')->default(true);
            $table->timestamps();
            $table->index('referral_id');
            $table->index('bill_line_id');
            $table->index('bill_id');
        });

        Schema::create('diag_referral_pays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('referrer_id')->constrained('diag_referrers');
            $table->date('day');
            $table->bigInteger('paisa');
            // given, undone
            $table->string('state', 6)->default('given');
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->cascadeOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'referrer_id']);
            $table->index('voucher_id');
        });

        // The doctor on a bill (made without a key by M77.02).
        Schema::table('diag_bills', function (Blueprint $table) {
            $table->foreign('referrer_id', 'diag_bills_referrer_fk')->references('id')->on('diag_referrers')->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE diag_referrers ADD CONSTRAINT diag_referrers_check CHECK (state IN ('active', 'off'))");
            DB::statement('ALTER TABLE diag_referrer_rates ADD CONSTRAINT diag_referrer_rates_check CHECK ((permyriad IS NULL) <> (each_paisa IS NULL) AND (permyriad IS NULL OR permyriad <= 10000) AND (each_paisa IS NULL OR each_paisa >= 0) AND (test_id IS NULL OR test_kind IS NULL))');
            DB::statement("ALTER TABLE diag_referrals ADD CONSTRAINT diag_referrals_check CHECK (state IN ('owed', 'undone') AND total_paisa > 0 AND until_day >= from_day)");
            DB::statement("ALTER TABLE diag_referral_lines ADD CONSTRAINT diag_referral_lines_check CHECK ((kind = 'fee' AND fee_paisa >= 0) OR (kind = 'back' AND fee_paisa < 0) OR (kind = 'more' AND fee_paisa > 0))");
            // A test counts once while its reckoning stands.
            DB::statement("CREATE UNIQUE INDEX diag_referral_lines_once ON diag_referral_lines (bill_line_id) WHERE stands AND kind = 'fee'");
            DB::statement("ALTER TABLE diag_referral_pays ADD CONSTRAINT diag_referral_pays_check CHECK (state IN ('given', 'undone') AND paisa > 0)");
        }
    }

    public function down(): void
    {
        Schema::table('diag_bills', fn (Blueprint $table) => $table->dropForeign('diag_bills_referrer_fk'));
        Schema::dropIfExists('diag_referral_pays');
        Schema::dropIfExists('diag_referral_lines');
        Schema::dropIfExists('diag_referrals');
        Schema::dropIfExists('diag_referrer_rates');
        Schema::dropIfExists('diag_referrers');
    }
};
