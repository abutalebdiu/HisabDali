<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M49.03 Loans of an association to its members (batch 30). coop_loans is the
 * request and what was decided; once the money is paid out loan_id names the
 * loan of M13.05, and the money itself is only ever in vouchers.
 * coop_loan_lets is what was let off. loans.charge_account says that a loan
 * was given here and on which account its service charge is written.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coop_loans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->integer('number');
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->date('asked_on');
            $table->bigInteger('amount_paisa');
            $table->string('purpose', 200)->nullable();
            $table->string('freq', 10);
            $table->smallInteger('count');
            // The society's own figure: nothing, a fixed sum, or a percent of the loan, once. charge_paisa is what it comes to.
            $table->string('charge_kind', 10)->default('none');
            $table->integer('charge_bp')->nullable();
            $table->bigInteger('charge_paisa')->default(0);
            $table->string('note', 500)->nullable();
            $table->string('status', 12)->default('requested');
            $table->date('decided_on')->nullable();
            $table->string('decision_words', 500)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUuid('loan_id')->nullable()->unique()->constrained('loans')->restrictOnDelete();
            $table->uuid('form_key')->nullable();
            $table->uuid('pay_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'number']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'status']);
            $table->index('party_id');
        });

        Schema::create('coop_loan_guarantors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('coop_loan_id')->constrained('coop_loans')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['coop_loan_id', 'party_id']);
            $table->index('party_id');
        });

        Schema::create('coop_loan_lets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('coop_loan_id')->constrained('coop_loans')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->date('day');
            $table->bigInteger('paisa');
            $table->string('reason', 200);
            // Of the loan itself: the voucher that writes it off. Of the charge: the payment it was part of, or none.
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 250)->nullable();
            $table->timestamps();
            $table->index('coop_loan_id');
            $table->unique(['business_id', 'form_key', 'kind']);
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->string('charge_account', 10)->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE coop_loans ADD CONSTRAINT coop_loans_status_check CHECK (status IN ('requested', 'approved', 'refused', 'withdrawn', 'paid'))");
            DB::statement("ALTER TABLE coop_loans ADD CONSTRAINT coop_loans_paid_check CHECK ((status = 'paid') = (loan_id IS NOT NULL))");
            DB::statement("ALTER TABLE coop_loans ADD CONSTRAINT coop_loans_sums_check CHECK (amount_paisa > 0 AND charge_paisa >= 0 AND count > 0 AND freq IN ('once', 'weekly', 'monthly'))");
            DB::statement("ALTER TABLE coop_loans ADD CONSTRAINT coop_loans_charge_check CHECK ((charge_kind = 'none' AND charge_paisa = 0) OR charge_kind = 'fixed' OR (charge_kind = 'percent' AND charge_bp IS NOT NULL))");
            DB::statement("ALTER TABLE coop_loan_lets ADD CONSTRAINT coop_loan_lets_check CHECK (paisa > 0 AND kind IN ('charge', 'loan') AND (kind = 'charge' OR voucher_id IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn('charge_account');
        });
        Schema::dropIfExists('coop_loan_lets');
        Schema::dropIfExists('coop_loan_guarantors');
        Schema::dropIfExists('coop_loans');
    }
};
