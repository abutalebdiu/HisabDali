<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M45.05 A client can get back what is left of his advance: one more kind of con_money_entries. Added by hand (batch 29). */
return new class extends Migration
{
    private const KINDS = "'bill', 'advance', 'retention', 'security', 'retention_lost', 'security_lost', 'vat_settled', 'tax_settled'";

    public function up(): void
    {
        $this->check(self::KINDS.", 'advance_back'");
    }

    public function down(): void
    {
        // With such rows in place the wider check has to stay.
        DB::table('con_money_entries')->where('kind', 'advance_back')->exists() || $this->check(self::KINDS);
    }

    private function check(string $kinds): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE con_money_entries DROP CONSTRAINT IF EXISTS con_money_entries_check');
        DB::statement("ALTER TABLE con_money_entries ADD CONSTRAINT con_money_entries_check CHECK (amount_paisa > 0 AND cash_paisa >= 0 AND retention_paisa >= 0 AND other_paisa >= 0 AND kind IN ({$kinds}))");
    }
};
