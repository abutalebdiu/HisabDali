<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M18.11 Sending sellers the money of orders paid online: where a seller
 * wants it (seller_payout_accounts, looked at by an admin first), and one
 * payout with the money of several orders (seller_payouts; the orders are
 * the payment_holds that carry its id). offset_paisa is what was kept for
 * other dues of the seller to HisabDali. No money moves here: a second admin
 * agrees, somebody has the provider or the bank send it, and its reference
 * is written down. Added by hand (batch 16).
 */
return new class extends Migration
{
    private const KINDS = "'commission', 'vat', 'tax', 'commission_back', 'vat_back', 'tax_back', 'payment', 'adjustment', 'withheld'";

    public function up(): void
    {
        Schema::create('seller_payout_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->string('kind', 10);
            $table->string('holder_name', 120);
            // Encrypted; only the last four digits are readable.
            $table->text('number');
            $table->string('last4', 4);
            $table->string('bank_name', 120)->nullable();
            $table->string('branch_name', 120)->nullable();
            $table->string('routing_no', 9)->nullable();
            $table->string('state', 10)->default('waiting');
            $table->string('note', 200)->nullable();
            // Money goes there only from this time on: a stolen login cannot send it away at once.
            $table->timestamp('usable_from')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'state']);
            $table->index(['state', 'created_at']);
        });

        Schema::create('seller_payouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // PO-26-000001
            $table->string('number', 20)->unique();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->string('gateway', 20);
            $table->string('settle_mode', 10);
            $table->string('state', 10)->default('draft');
            $table->foreignUuid('payout_account_id')->nullable()->constrained('seller_payout_accounts')->restrictOnDelete();
            $table->unsignedInteger('orders')->default(0);
            // Left of what the buyers paid, and what is kept out of it: commission with VAT and tax, the gateway's fee, other dues.
            $table->bigInteger('left_paisa')->default(0);
            $table->bigInteger('withheld_paisa')->default(0);
            $table->bigInteger('fee_paisa')->default(0);
            $table->bigInteger('offset_paisa')->default(0);
            $table->bigInteger('net_paisa')->default(0);
            $table->foreignUuid('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->date('sent_on')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('reference', 100)->nullable();
            $table->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('note', 300)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'state']);
            $table->index(['state', 'created_at']);
            $table->index(['sent_on']);
        });

        Schema::table('payment_holds', function (Blueprint $table) {
            $table->foreignUuid('payout_id')->nullable()->constrained('seller_payouts')->nullOnDelete();
            $table->bigInteger('offset_paisa')->default(0);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE seller_payout_accounts ADD CONSTRAINT seller_payout_accounts_check CHECK (kind IN ('bank', 'bkash', 'nagad', 'rocket') AND state IN ('waiting', 'approved', 'refused', 'replaced') AND (state <> 'approved' OR usable_from IS NOT NULL) AND (kind <> 'bank' OR (bank_name IS NOT NULL AND routing_no IS NOT NULL)))");
            DB::statement("CREATE UNIQUE INDEX seller_payout_accounts_one_approved ON seller_payout_accounts (business_id) WHERE state = 'approved'");
            DB::statement("CREATE UNIQUE INDEX seller_payout_accounts_one_waiting ON seller_payout_accounts (business_id) WHERE state = 'waiting'");
            DB::statement("ALTER TABLE seller_payouts ADD CONSTRAINT seller_payouts_state_check CHECK (state IN ('draft', 'approved', 'sent', 'cancelled') AND settle_mode IN ('provider', 'platform') AND (state = 'sent') = (sent_at IS NOT NULL) AND (state <> 'sent' OR (reference IS NOT NULL AND sent_on IS NOT NULL)))");
            DB::statement('ALTER TABLE seller_payouts ADD CONSTRAINT seller_payouts_sum_check CHECK (withheld_paisa >= 0 AND fee_paisa >= 0 AND offset_paisa >= 0 AND net_paisa >= 0 AND net_paisa = left_paisa - withheld_paisa - fee_paisa - offset_paisa)');
            DB::statement("CREATE UNIQUE INDEX seller_payouts_one_open ON seller_payouts (business_id, gateway) WHERE state IN ('draft', 'approved')");
            DB::statement('ALTER TABLE payment_holds DROP CONSTRAINT IF EXISTS payment_holds_figures_check');
            DB::statement('ALTER TABLE payment_holds ADD CONSTRAINT payment_holds_figures_check CHECK (amount_paisa > 0 AND refund_paisa BETWEEN 0 AND amount_paisa AND fee_paisa >= 0 AND withheld_paisa >= 0 AND offset_paisa >= 0 AND released_paisa >= 0 AND refund_paisa + withheld_paisa + offset_paisa + released_paisa <= amount_paisa)');
            $this->kinds(self::KINDS.", 'offset'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_holds DROP CONSTRAINT IF EXISTS payment_holds_figures_check');
            DB::statement('ALTER TABLE payment_holds ADD CONSTRAINT payment_holds_figures_check CHECK (amount_paisa > 0 AND refund_paisa BETWEEN 0 AND amount_paisa AND fee_paisa >= 0 AND withheld_paisa >= 0 AND released_paisa >= 0 AND refund_paisa + withheld_paisa + released_paisa <= amount_paisa)');

            // Entries are final, so with some of the new kind there the old check cannot come back.
            if (DB::table('seller_ledger_entries')->where('kind', 'offset')->doesntExist()) {
                $this->kinds(self::KINDS);
            }
        }

        Schema::table('payment_holds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payout_id');
            $table->dropColumn('offset_paisa');
        });
        Schema::dropIfExists('seller_payouts');
        Schema::dropIfExists('seller_payout_accounts');
    }

    private function kinds(string $list): void
    {
        DB::statement('ALTER TABLE seller_ledger_entries DROP CONSTRAINT IF EXISTS seller_ledger_entries_kind_check');
        DB::statement("ALTER TABLE seller_ledger_entries ADD CONSTRAINT seller_ledger_entries_kind_check CHECK (kind IN ($list))");
    }
};
