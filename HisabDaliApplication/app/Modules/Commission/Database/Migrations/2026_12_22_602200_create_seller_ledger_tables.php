<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M18.05, M18.09 What a seller owes HisabDali. seller_accounts holds one row
 * per seller: the balance now (plus = the seller owes, minus = paid too
 * much), their own limit and more time if the admin gave any, and since when
 * they were warned or are stopped. seller_ledger_entries is the history: only
 * added to, never changed or deleted (a trigger refuses it); a mistake is put
 * right with an adjustment. Added by hand (batch 14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->unique()->constrained('businesses')->restrictOnDelete();
            $table->bigInteger('balance_paisa')->default(0);
            // Null = the limit of the settings; 0 = no limit for this seller.
            $table->bigInteger('due_limit_paisa')->nullable();
            // Not stopped before the day after this one.
            $table->date('extra_until')->nullable();
            $table->string('limit_note', 200)->nullable();
            $table->timestamp('warned_at')->nullable();
            $table->timestamp('over_since')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->string('stop_reason', 10)->nullable();
            $table->timestamps();

            $table->index('stopped_at');
        });

        Schema::create('seller_ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->bigInteger('entry_no');
            $table->date('entry_on');
            $table->string('kind', 20);
            $table->bigInteger('amount_paisa');
            $table->bigInteger('balance_after_paisa');
            $table->foreignUuid('seller_order_id')->nullable()->constrained('seller_orders')->restrictOnDelete();
            $table->foreignUuid('order_return_id')->nullable()->constrained('order_returns')->restrictOnDelete();
            $table->foreignUuid('seller_payment_id')->nullable()->constrained('seller_payments')->restrictOnDelete();
            // Goods the commission or tax was worked out on, and the rate (hundredths of a percent; none for several rates).
            $table->bigInteger('base_paisa')->nullable();
            $table->unsignedInteger('rate_bp')->nullable();
            $table->string('note', 300)->nullable();
            // No foreign key: ON DELETE SET NULL would be an update, which the trigger refuses.
            $table->uuid('created_by')->nullable();
            $table->timestamp('created_at');

            $table->unique(['business_id', 'entry_no']);
            $table->index(['business_id', 'entry_on']);
            $table->index('seller_order_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE seller_accounts ADD CONSTRAINT seller_accounts_stop_check CHECK ((stopped_at IS NULL) = (stop_reason IS NULL) AND (stop_reason IS NULL OR stop_reason IN ('limit', 'invoice')))");
            DB::statement('ALTER TABLE seller_accounts ADD CONSTRAINT seller_accounts_limit_check CHECK (due_limit_paisa IS NULL OR due_limit_paisa >= 0)');
            DB::statement("ALTER TABLE seller_ledger_entries ADD CONSTRAINT seller_ledger_entries_kind_check CHECK (kind IN ('commission', 'vat', 'tax', 'commission_back', 'vat_back', 'tax_back', 'payment', 'adjustment'))");
            DB::statement("ALTER TABLE seller_ledger_entries ADD CONSTRAINT seller_ledger_entries_sign_check CHECK (CASE WHEN kind IN ('commission', 'vat', 'tax') THEN amount_paisa > 0 WHEN kind = 'adjustment' THEN amount_paisa <> 0 ELSE amount_paisa < 0 END)");
            DB::statement("CREATE UNIQUE INDEX seller_ledger_entries_once_order ON seller_ledger_entries (seller_order_id, kind) WHERE order_return_id IS NULL AND seller_order_id IS NOT NULL");
            DB::statement('CREATE UNIQUE INDEX seller_ledger_entries_once_return ON seller_ledger_entries (order_return_id, kind) WHERE order_return_id IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX seller_ledger_entries_once_payment ON seller_ledger_entries (seller_payment_id) WHERE seller_payment_id IS NOT NULL');
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION seller_ledger_entries_are_final() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'Seller ledger entries cannot be changed or deleted; add an adjustment instead';
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER seller_ledger_entries_final BEFORE UPDATE OR DELETE ON seller_ledger_entries
                    FOR EACH ROW EXECUTE FUNCTION seller_ledger_entries_are_final();
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS seller_ledger_entries_final ON seller_ledger_entries; DROP FUNCTION IF EXISTS seller_ledger_entries_are_final();');
        }

        Schema::dropIfExists('seller_ledger_entries');
        Schema::dropIfExists('seller_accounts');
    }
};
