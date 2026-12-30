<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M81.16, M80.18 An online payment can be for a membership of services, or for a safe deal between two people. Added by hand (batch 48). */
return new class extends Migration
{
    private const OLD = "'order', 'invoice', 'sms', 'ai_credit', 'ad', 'ad_package', 'service_bill'";

    public function up(): void
    {
        $this->purposes(self::OLD.", 'service_member', 'safe_deal'");
    }

    public function down(): void
    {
        // With money of these in the table the longer list stays: the rows are papers of money.
        if (DB::table('online_payments')->whereIn('purpose', ['service_member', 'safe_deal'])->doesntExist()) {
            $this->purposes(self::OLD);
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
