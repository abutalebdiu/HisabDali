<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M84.04 A customer gets money back for work: the commission on it goes too.
 * What went back stands beside the commission; what was reckoned already is
 * an entry below zero in the wages (work_entries, garage_commission_back),
 * set off in the next reckoning. No row changes. Added by hand (batch 51).
 */
return new class extends Migration
{
    private const BACK = 'garage_commission_back';

    /** The wider condition on a sum, in the words of the database. */
    private const WIDE = '/\(\(amount_paisa >= 0\) OR \(\(kind\)::text = \'job\'::text\)\)|\(\(amount_paisa >= 0\) OR \(\(\(kind\)::text = \'job\'::text\) AND \(\(source_type\)::text = \''.self::BACK.'\'::text\)\)\)/';

    public function up(): void
    {
        Schema::table('garage_commissions', function (Blueprint $table) {
            $table->bigInteger('back_paisa')->default(0);
            $table->bigInteger('back_base_paisa')->default(0);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE garage_commissions ADD CONSTRAINT garage_commissions_back_check CHECK (back_paisa BETWEEN 0 AND coalesce(amount_paisa, 0) AND back_base_paisa BETWEEN 0 AND base_paisa)');
        $this->rule('work_entries', 'amount_paisa >= 0', "(amount_paisa >= 0 OR (kind = 'job' AND source_type = '".self::BACK."'))");
        $this->rule('work_wage_lines', 'amount_paisa >= 0', "(amount_paisa >= 0 OR kind = 'job')");
        DB::statement('DROP INDEX work_entries_once');
        DB::statement("CREATE UNIQUE INDEX work_entries_once ON work_entries (source_type, source_id, party_id, (COALESCE(lower(step), ''))) WHERE dropped_at IS NULL AND source_id IS NOT NULL AND source_type <> '".self::BACK."'");
    }

    public function down(): void
    {
        // With such entries in the wages the wider rules stay: they are papers of money.
        if (DB::getDriverName() === 'pgsql' && DB::table('work_entries')->where('source_type', self::BACK)->doesntExist() && DB::table('work_wage_lines')->where('kind', '!=', 'hand')->where('amount_paisa', '<', 0)->doesntExist()) {
            $this->rule('work_entries', "(amount_paisa >= 0 OR (kind = 'job' AND source_type = '".self::BACK."'))", 'amount_paisa >= 0');
            $this->rule('work_wage_lines', "(amount_paisa >= 0 OR kind = 'job')", 'amount_paisa >= 0');
            DB::statement('DROP INDEX work_entries_once');
            DB::statement("CREATE UNIQUE INDEX work_entries_once ON work_entries (source_type, source_id, party_id, (COALESCE(lower(step), ''))) WHERE dropped_at IS NULL AND source_id IS NOT NULL");
        }

        Schema::table('garage_commissions', fn (Blueprint $table) => $table->dropColumn(['back_paisa', 'back_base_paisa']));
    }

    /** The rule of a table as it stands with one condition in it changed; the database writes casts and brackets of its own. */
    private function rule(string $table, string $old, string $new): void
    {
        $rule = (string) DB::scalar('select pg_get_constraintdef(oid) from pg_constraint where conname = ? and conrelid = ?::regclass', [$table.'_check', $table]);

        // Still the wider one: a way back with such entries in the wages left it (down).
        if ($old === 'amount_paisa >= 0' && preg_match(self::WIDE, $rule) === 1) {
            return;
        }

        $find = $old === 'amount_paisa >= 0' ? '/\(amount_paisa >= (0|\'0\'::(bigint|integer))\)/' : self::WIDE;
        $made = preg_replace($find, '('.$new.')', $rule, 1, $n);

        if ($n !== 1) {
            throw new RuntimeException('The rule of '.$table.' is not as expected: '.$rule);
        }

        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_check");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_check ".$made);
    }
};
