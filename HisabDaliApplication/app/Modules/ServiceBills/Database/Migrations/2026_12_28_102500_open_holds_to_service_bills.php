<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M81.09 Money of a service bill paid online: online_payments knows the
 * purpose service_bill, and a hold is of one order or of one bill. A bill is
 * paid online once. Runs after 102100, which gave the seller's ledger its
 * service_bill_id. Added by hand (batch 23).
 */
return new class extends Migration
{
    private const PURPOSES = "'order', 'invoice', 'sms', 'ai_credit', 'ad', 'ad_package'";

    public function up(): void
    {
        Schema::table('payment_holds', function (Blueprint $table) {
            $table->foreignUuid('service_bill_id')->nullable()->unique()->constrained('service_bills')->restrictOnDelete();
        });
        // After a rollback with money of bills in place: the payment knows whose bill it was.
        DB::statement("UPDATE payment_holds SET service_bill_id = p.about_id FROM online_payments p WHERE p.id = payment_holds.online_payment_id AND payment_holds.seller_order_id IS NULL AND p.purpose = 'service_bill' AND EXISTS (SELECT 1 FROM service_bills b WHERE b.id = p.about_id)");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_holds ALTER COLUMN seller_order_id DROP NOT NULL');
            // A bill that is gone with its tables leaves a paper of money behind; new rows are always checked.
            DB::statement('ALTER TABLE payment_holds ADD CONSTRAINT payment_holds_one_check CHECK ((seller_order_id IS NULL) <> (service_bill_id IS NULL)) NOT VALID');
            $this->purposes(self::PURPOSES.", 'service_bill'");
            // What stands in the ledger about one bill: asked for every hold that waits.
            DB::statement('CREATE INDEX seller_ledger_entries_service_bill ON seller_ledger_entries (service_bill_id) WHERE service_bill_id IS NOT NULL');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS seller_ledger_entries_service_bill');
            DB::statement('ALTER TABLE payment_holds DROP CONSTRAINT IF EXISTS payment_holds_one_check');

            // With money of bills in the tables the wider rules stay: the rows are papers of money.
            if (DB::table('payment_holds')->whereNull('seller_order_id')->doesntExist()) {
                DB::statement('ALTER TABLE payment_holds ALTER COLUMN seller_order_id SET NOT NULL');
            }

            if (DB::table('online_payments')->where('purpose', 'service_bill')->doesntExist()) {
                $this->purposes(self::PURPOSES);
            }
        }

        Schema::table('payment_holds', fn (Blueprint $table) => $table->dropConstrainedForeignId('service_bill_id'));
    }

    private function purposes(string $list): void
    {
        DB::statement('ALTER TABLE online_payments DROP CONSTRAINT IF EXISTS online_payments_purpose_check');
        DB::statement("ALTER TABLE online_payments ADD CONSTRAINT online_payments_purpose_check CHECK (purpose IN ({$list}) AND (purpose = 'order') = (shop_order_id IS NOT NULL) AND (purpose = 'order') = (about_id IS NULL))");
    }
};
