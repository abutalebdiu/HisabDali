<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M81.16 A bill of a service can have a discount that was agreed when it was
 * booked, that of a member. It is a sum of its
 * own (less_paisa) and a line of its own (kind "less", below zero), and the
 * total is what is left. Added by hand (batch 48).
 */
return new class extends Migration
{
    private const KINDS = "'work', 'labour', 'part', 'visit', 'cancel', 'fee'";

    public function up(): void
    {
        if (! Schema::hasColumn('service_bills', 'less_paisa')) {
            Schema::table('service_bills', fn (Blueprint $table) => $table->bigInteger('less_paisa')->default(0));
        }

        $this->checks(' - less_paisa AND less_paisa >= 0', 'kind IN ('.self::KINDS.", 'less') AND qty > 0 AND CASE WHEN kind = 'less' THEN amount_paisa < 0 ELSE amount_paisa >= 0 END");
    }

    public function down(): void
    {
        // With such bills in the table the wider form stays: they are papers of money.
        if (DB::table('service_bills')->where('less_paisa', '>', 0)->doesntExist()) {
            $this->checks('', 'kind IN ('.self::KINDS.') AND qty > 0 AND amount_paisa >= 0');
            Schema::table('service_bills', fn (Blueprint $table) => $table->dropColumn('less_paisa'));
        }
    }

    private function checks(string $less, string $lines): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE service_bills DROP CONSTRAINT IF EXISTS service_bills_check');
        DB::statement("ALTER TABLE service_bills ADD CONSTRAINT service_bills_check CHECK (kind IN ('work', 'cancel') AND state IN ('due', 'part', 'paid', 'let_off') AND total_paisa >= 0 AND total_paisa = labour_paisa + parts_paisa + visit_paisa + cancel_paisa + service_fee_paisa{$less} AND paid_paisa >= 0 AND let_off_paisa >= 0 AND paid_paisa + let_off_paisa <= total_paisa AND commission_bp BETWEEN 0 AND 10000 AND commission_paisa >= 0)");
        DB::statement('ALTER TABLE service_bill_lines DROP CONSTRAINT IF EXISTS service_bill_lines_check');
        DB::statement("ALTER TABLE service_bill_lines ADD CONSTRAINT service_bill_lines_check CHECK ({$lines})");
    }
};
