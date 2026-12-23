<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M79.10 Tax on salary and the provident fund of a business's employees.
 * Written only by App\Modules\StaffFunds\Support\{TaxCards,TaxDeposits,
 * SalaryKept,PfBook}. What is owed stands in the ledger (2170, 2175, 2180);
 * gratuity has no table of its own. Added by hand (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        // What an employee told about their tax. The group somebody belongs to, dependants and the TIN are encrypted.
        Schema::create('staff_tax_cards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->unique()->constrained('employees')->cascadeOnDelete();
            $table->boolean('is_on')->default(false);
            $table->text('category_enc')->nullable();
            $table->text('dependants_enc')->nullable();
            $table->text('tin_enc')->nullable();
            $table->string('tin_last4', 4)->nullable();
            // The income year the three sums below were told for; in another year they count as nothing.
            $table->string('told_year', 7)->nullable();
            $table->bigInteger('investment_paisa')->default(0);
            // Earned and kept earlier in that year outside this software (before it was used, or another employer).
            $table->bigInteger('before_income_paisa')->default(0);
            $table->bigInteger('before_tax_paisa')->default(0);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('business_id');
        });

        // The tax an approved salary kept, with the sum as it was worked out (encrypted: it shows the group).
        Schema::create('staff_tax_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            $table->foreignUuid('pay_run_id')->constrained('pay_runs')->cascadeOnDelete();
            $table->foreignUuid('salary_tax_year_id')->constrained('salary_tax_years');
            $table->string('income_year', 7);
            $table->char('month', 7);
            $table->bigInteger('pay_paisa');
            $table->bigInteger('tax_paisa');
            $table->text('sums_enc')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();

            $table->unique(['pay_run_id', 'employee_id']);
            $table->index(['business_id', 'month']);
            $table->index(['employee_id', 'income_year']);
        });

        Schema::create('staff_tax_deposits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers');
            $table->char('month', 7);
            $table->bigInteger('amount_paisa');
            $table->string('challan_no', 60);
            $table->date('challan_on');
            $table->uuid('form_key');
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'month']);
        });

        // Who takes part in the provident fund, from which day until which.
        Schema::create('staff_pf_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('from_on');
            $table->date('until_on')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'employee_id']);
        });

        // The register of the fund. place books = the business holds it (2175), fund = it stands in the fund's own bank.
        Schema::create('staff_pf_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            $table->foreignUuid('party_id')->constrained('parties');
            $table->string('place', 5);
            $table->string('kind', 8);
            $table->date('day');
            // Minus = it went out.
            $table->bigInteger('own_paisa');
            $table->bigInteger('business_paisa');
            $table->foreignUuid('pay_run_id')->nullable()->constrained('pay_runs')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers');
            // A final settlement (M79.11) that paid it out.
            $table->string('source_type', 100)->nullable();
            $table->uuid('source_id')->nullable();
            // Rows written by one press belong together.
            $table->uuid('batch');
            $table->string('note', 200)->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'place']);
            $table->index(['employee_id', 'day']);
            $table->index('batch');
            $table->index(['source_type', 'source_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE staff_tax_rows ADD CONSTRAINT staff_tax_rows_check CHECK (tax_paisa >= 0 AND pay_paisa >= 0)');
            DB::statement('ALTER TABLE staff_tax_deposits ADD CONSTRAINT staff_tax_deposits_check CHECK (amount_paisa > 0)');
            DB::statement('ALTER TABLE staff_tax_cards ADD CONSTRAINT staff_tax_cards_check CHECK (investment_paisa >= 0 AND before_income_paisa >= 0 AND before_tax_paisa >= 0)');
            DB::statement('ALTER TABLE staff_pf_members ADD CONSTRAINT staff_pf_members_check CHECK (until_on IS NULL OR until_on >= from_on)');
            DB::statement('CREATE UNIQUE INDEX staff_pf_members_one_open ON staff_pf_members (employee_id) WHERE until_on IS NULL');
            DB::statement("ALTER TABLE staff_pf_rows ADD CONSTRAINT staff_pf_rows_check CHECK (place IN ('books', 'fund') AND kind IN ('salary', 'opening', 'interest', 'moved', 'paid'))");
        }
    }

    public function down(): void
    {
        foreach (['staff_pf_rows', 'staff_pf_members', 'staff_tax_deposits', 'staff_tax_rows', 'staff_tax_cards'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
