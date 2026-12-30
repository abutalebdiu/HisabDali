<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M07.03 A wage payment may take off an advance besides the money, or only
 * that: then no account of money is in it. From now on a payment written on
 * the farm's pay page is a voucher (WP); older rows keep their own entry.
 * Added by hand (batch 50).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('labour_wage_payments', function (Blueprint $table) {
            $table->bigInteger('deduct_paisa')->default(0);
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE labour_wage_payments ALTER COLUMN account_id DROP NOT NULL');
            DB::statement('ALTER TABLE labour_wage_payments DROP CONSTRAINT labour_wage_payments_amount_check');
            DB::statement('ALTER TABLE labour_wage_payments ADD CONSTRAINT labour_wage_payments_amount_check CHECK (amount_paisa >= 0 AND deduct_paisa >= 0 AND amount_paisa + deduct_paisa > 0 AND (amount_paisa = 0 OR account_id IS NOT NULL))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // The old table knows one sum and always an account: all that was settled, and cash where no money was in it. The books keep the truth.
            DB::statement("UPDATE labour_wage_payments p SET amount_paisa = p.amount_paisa + p.deduct_paisa, account_id = coalesce(p.account_id, (SELECT a.id FROM accounts a WHERE a.business_id = p.business_id AND a.code = '1010' LIMIT 1)) WHERE p.deduct_paisa > 0");
            DB::statement('ALTER TABLE labour_wage_payments DROP CONSTRAINT labour_wage_payments_amount_check');
            DB::statement('ALTER TABLE labour_wage_payments ADD CONSTRAINT labour_wage_payments_amount_check CHECK (amount_paisa > 0)');
            DB::statement('ALTER TABLE labour_wage_payments ALTER COLUMN account_id SET NOT NULL');
        }

        Schema::table('labour_wage_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voucher_id');
            $table->dropColumn('deduct_paisa');
        });
    }
};
