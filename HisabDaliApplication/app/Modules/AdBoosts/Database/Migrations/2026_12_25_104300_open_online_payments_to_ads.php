<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.11 An online payment can also be for something bought for an ad
 * (purpose "ad"), and an ad that was sold remembers the entry in its poster's
 * own book, so that the income is written once (M80.09). Added by hand
 * (batch 20).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->purposes("'order', 'invoice', 'sms', 'ai_credit', 'ad'");

        Schema::table('ads', fn (Blueprint $table) => $table->foreignUuid('income_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('ads', fn (Blueprint $table) => $table->dropConstrainedForeignId('income_voucher_id'));

        // With money of ads in the table the longer list stays: the rows are papers of money.
        if (DB::table('online_payments')->where('purpose', 'ad')->doesntExist()) {
            $this->purposes("'order', 'invoice', 'sms', 'ai_credit'");
        }
    }

    private function purposes(string $list): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE online_payments DROP CONSTRAINT IF EXISTS online_payments_purpose_check');
            DB::statement("ALTER TABLE online_payments ADD CONSTRAINT online_payments_purpose_check CHECK (purpose IN ({$list}) AND (purpose = 'order') = (shop_order_id IS NOT NULL) AND (purpose = 'order') = (about_id IS NULL))");
        }
    }
};
