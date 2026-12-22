<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M21.03 The licence to advertise pesticide is a kind of its own, not the
 * one to sell it (Plan/00_Audit_Report.md A-03). Going back, such papers
 * become "other". Added by hand (batch 18).
 */
return new class extends Migration
{
    private const TYPES = ['trade', 'pesticide', 'seed', 'fertilizer', 'drug', 'vet_drug', 'food', 'other'];

    public function up(): void
    {
        $this->allow([...self::TYPES, 'pesticide_ad']);
    }

    public function down(): void
    {
        DB::table('seller_licences')->where('licence_type', 'pesticide_ad')->update(['licence_type' => 'other']);
        $this->allow(self::TYPES);
    }

    /** @param list<string> $types */
    private function allow(array $types): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE seller_licences DROP CONSTRAINT IF EXISTS seller_licences_licence_type_check');
            DB::statement("ALTER TABLE seller_licences ADD CONSTRAINT seller_licences_licence_type_check CHECK (licence_type IN ('".implode("', '", $types)."'))");
        }
    }
};
