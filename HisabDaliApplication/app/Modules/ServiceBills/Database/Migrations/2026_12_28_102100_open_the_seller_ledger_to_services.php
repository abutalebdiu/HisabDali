<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M81.09, M81.14 A provider of services owes HisabDali commission and fees in
 * the same ledger as a seller: which bill an entry is about, the kinds
 * service_fee, job_fee and monthly_fee, and the monthly invoice with the fees
 * and the jobs on lines of their own. service_month_fees is one row for each
 * provider and month that was charged. Added by hand (batch 23).
 */
return new class extends Migration
{
    private const KINDS = "'commission', 'vat', 'tax', 'commission_back', 'vat_back', 'tax_back', 'payment', 'adjustment', 'withheld', 'offset', 'coupon', 'coupon_back'";

    private const PLUS = "'commission', 'vat', 'tax', 'coupon_back'";

    private const FEES = "'service_fee', 'job_fee', 'monthly_fee'";

    public function up(): void
    {
        Schema::table('seller_ledger_entries', fn (Blueprint $table) => $table->foreignUuid('service_bill_id')->nullable()->constrained('service_bills')->restrictOnDelete());
        Schema::table('commission_invoices', function (Blueprint $table) {
            $table->unsignedInteger('jobs')->default(0);
            // What the jobs came to for the provider: without HisabDali's fee of the buyer.
            $table->bigInteger('jobs_paisa')->default(0);
            $table->bigInteger('fees_paisa')->default(0);
        });
        Schema::create('service_month_fees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_provider_id')->constrained('service_providers')->restrictOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            // The first day of the month it is for.
            $table->date('month');
            $table->bigInteger('amount_paisa');
            $table->timestamp('created_at')->nullable();

            $table->unique(['service_provider_id', 'month']);
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            $this->ledger(self::KINDS.', '.self::FEES, self::PLUS.', '.self::FEES);
            // Each part of a bill stands in the ledger once; money kept out of online payments may come more than once.
            DB::statement("CREATE UNIQUE INDEX seller_ledger_entries_once_service ON seller_ledger_entries (service_bill_id, kind) WHERE service_bill_id IS NOT NULL AND kind IN ('commission', 'vat', 'service_fee', 'job_fee')");
            $this->total('commission_paisa + vat_paisa + tax_paisa + other_paisa + fees_paisa');
            DB::statement('ALTER TABLE service_month_fees ADD CONSTRAINT service_month_fees_check CHECK (amount_paisa > 0 AND extract(day from month) = 1)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS seller_ledger_entries_once_service');

            // Entries are final, so with some of the new kinds there the old checks cannot come back.
            if (DB::table('seller_ledger_entries')->whereIn('kind', ['service_fee', 'job_fee', 'monthly_fee'])->doesntExist()) {
                $this->ledger(self::KINDS, self::PLUS);
            }

            // The sum of an invoice stays what it was: its fees go to the other amounts.
            DB::statement('ALTER TABLE commission_invoices DROP CONSTRAINT IF EXISTS commission_invoices_total_check');
            DB::table('commission_invoices')->where('fees_paisa', '!=', 0)->update(['other_paisa' => DB::raw('other_paisa + fees_paisa')]);
            $this->total('commission_paisa + vat_paisa + tax_paisa + other_paisa');
        }

        Schema::table('commission_invoices', fn (Blueprint $table) => $table->dropColumn(['jobs', 'jobs_paisa', 'fees_paisa']));
        Schema::table('seller_ledger_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('service_bill_id'));
        Schema::dropIfExists('service_month_fees');
    }

    private function ledger(string $kinds, string $plus): void
    {
        DB::statement('ALTER TABLE seller_ledger_entries DROP CONSTRAINT IF EXISTS seller_ledger_entries_kind_check');
        DB::statement("ALTER TABLE seller_ledger_entries ADD CONSTRAINT seller_ledger_entries_kind_check CHECK (kind IN ($kinds))");
        DB::statement('ALTER TABLE seller_ledger_entries DROP CONSTRAINT IF EXISTS seller_ledger_entries_sign_check');
        DB::statement("ALTER TABLE seller_ledger_entries ADD CONSTRAINT seller_ledger_entries_sign_check CHECK (CASE WHEN kind IN ($plus) THEN amount_paisa > 0 WHEN kind = 'adjustment' THEN amount_paisa <> 0 ELSE amount_paisa < 0 END)");
    }

    private function total(string $sum): void
    {
        DB::statement('ALTER TABLE commission_invoices DROP CONSTRAINT IF EXISTS commission_invoices_total_check');
        DB::statement("ALTER TABLE commission_invoices ADD CONSTRAINT commission_invoices_total_check CHECK (total_paisa = $sum)");
    }
};
