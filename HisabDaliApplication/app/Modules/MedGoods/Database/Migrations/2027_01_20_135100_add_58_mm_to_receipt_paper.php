<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M83.03 Receipts of the counter on the narrow roll (58 mm) too, for every shop. Added by hand (batch 46). */
return new class extends Migration
{
    public function up(): void
    {
        $this->allow("'thermal80', 'thermal58', 'a5', 'a4'");
    }

    public function down(): void
    {
        DB::table('pos_outlets')->where('receipt_paper', 'thermal58')->update(['receipt_paper' => 'thermal80']);
        $this->allow("'thermal80', 'a5', 'a4'");
    }

    private function allow(string $papers): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pos_outlets DROP CONSTRAINT IF EXISTS pos_outlets_receipt_paper_check');
            DB::statement("ALTER TABLE pos_outlets ADD CONSTRAINT pos_outlets_receipt_paper_check CHECK (receipt_paper IN ({$papers}))");
        }
    }
};
