<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** M84.04 The tables of work and wages (batch 42) serve a garage too: "garage" is one more trade. Added by hand (batch 47). */
return new class extends Migration
{
    private const TABLES = ['work_wage_rates', 'work_entries', 'work_wage_runs', 'work_wage_payments'];

    private const OLD = ['factory', 'furniture', 'brick'];

    public function up(): void
    {
        $this->allow([...self::OLD, 'garage']);
    }

    public function down(): void
    {
        foreach (['work_wage_lines' => 'run_id in (select id from work_wage_runs where trade = ?)', 'work_wage_payments' => 'trade = ?', 'work_entries' => 'trade = ?', 'work_wage_runs' => 'trade = ?', 'work_wage_rates' => 'trade = ?'] as $table => $where) {
            DB::table($table)->whereRaw($where, ['garage'])->delete();
        }

        $this->allow(self::OLD);
    }

    /** The rule of each table as it stands, with these trades in it. How the database writes a list of words differs (a restored copy has more casts), so the whole condition on the trade is taken, and no bracket more (mended in batch 51: a rule that a later migration wrote anew has the casts inside the list). @param list<string> $trades */
    private function allow(array $trades): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $in = "trade IN ('".implode("', '", $trades)."')";

        foreach (self::TABLES as $table) {
            $rule = (string) DB::scalar('select pg_get_constraintdef(oid) from pg_constraint where conname = ? and conrelid = ?::regclass', [$table.'_check', $table]);
            $new = preg_replace('/\(trade\)::text = ANY \((?:\(ARRAY\[[^\]]*\]\)::text\[\]|ARRAY\[[^\]]*\])\)/', $in, $rule, 1, $n);

            if ($n !== 1) {
                throw new RuntimeException('The rule of '.$table.' is not as expected: '.$rule);
            }

            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_check");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_check ".$new);
        }
    }
};
