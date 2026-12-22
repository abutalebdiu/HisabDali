<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M18.04 Commission HisabDali kept out of money paid online: the seller owes that much less. Added by hand (batch 15). */
return new class extends Migration
{
    private const OLD = "'commission', 'vat', 'tax', 'commission_back', 'vat_back', 'tax_back', 'payment', 'adjustment'";

    public function up(): void
    {
        $this->kinds(self::OLD.", 'withheld'");
    }

    public function down(): void
    {
        // Entries are final, so with some of the new kind there the old check cannot come back.
        if (DB::table('seller_ledger_entries')->where('kind', 'withheld')->doesntExist()) {
            $this->kinds(self::OLD);
        }
    }

    private function kinds(string $list): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE seller_ledger_entries DROP CONSTRAINT IF EXISTS seller_ledger_entries_kind_check');
            DB::statement("ALTER TABLE seller_ledger_entries ADD CONSTRAINT seller_ledger_entries_kind_check CHECK (kind IN ($list))");
        }
    }
};
