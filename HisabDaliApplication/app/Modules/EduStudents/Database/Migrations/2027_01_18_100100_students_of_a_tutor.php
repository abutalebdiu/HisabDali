<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M75.01, M75.02 The tables of students, fees and SMS of a school and a
 * coaching centre take a private tutor as a third house
 * (EduStudents\Support\Houses). Added by hand (batch 44).
 */
return new class extends Migration
{
    private const NONE = "'00000000-0000-0000-0000-000000000000'::uuid";

    /** Children first: down() takes the rows of a tutor away in this order. */
    private const TABLES = ['edu_messages', 'edu_receipts', 'edu_charges', 'edu_fee_months', 'edu_fee_heads', 'edu_consents', 'edu_enrolments', 'edu_students', 'edu_groups'];

    public function up(): void
    {
        $this->allow("'school', 'coaching', 'tutor'", "house <> 'school'", "'dues', 'receipt', 'absent'");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // The checks of the older version know no tutor: his rows go, the money stays in the books. Consents go only with this word said.
            DB::statement("select set_config('hisabdali.edu_forget', 'on', true)");

            foreach (self::TABLES as $table) {
                DB::table($table)->where('house', 'tutor')->delete();
            }

            // Marks of SMS on missed lessons, a kind the older version does not know; what was sent stays in the list of SMS.
            DB::table('edu_messages')->where('kind', 'absent')->delete();
        }

        $this->allow("'school', 'coaching'", "house = 'coaching'", "'dues', 'receipt'");
    }

    private function allow(string $houses, string $batches, string $messages): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $kinds = "kind IN ('monthly', 'admission', 'exam', 'other')";
        $slot = "(CASE WHEN {$batches} THEN COALESCE(group_id, ".self::NONE.') ELSE '.self::NONE.' END)';
        $checks = [
            'edu_groups_house_check' => ['edu_groups', "house IN ({$houses})"],
            'edu_students_house_check' => ['edu_students', "house IN ({$houses})"],
            'edu_enrolments_house_check' => ['edu_enrolments', "house IN ({$houses})"],
            'edu_consents_house_check' => ['edu_consents', "house IN ({$houses})"],
            'edu_students_relation_check' => ['edu_students', "relation IN ('father', 'mother', 'guardian') OR (relation = 'self' AND {$batches})"],
            'edu_fee_heads_check' => ['edu_fee_heads', "house IN ({$houses}) AND {$kinds} AND state IN ('active', 'off')"],
            'edu_fee_months_check' => ['edu_fee_months', "house IN ({$houses}) AND extract(day from month) = 1"],
            'edu_charges_check' => ['edu_charges', "house IN ({$houses}) AND {$kinds} AND gross_paisa >= 0 AND discount_paisa >= 0 AND let_off_paisa >= 0 AND discount_paisa + let_off_paisa <= gross_paisa AND (let_off_paisa = 0 OR let_off_why IS NOT NULL) AND (month IS NULL OR (kind = 'monthly' AND extract(day from month) = 1)) AND ((voided_at IS NULL) = (void_why IS NULL))"],
            'edu_receipts_check' => ['edu_receipts', "house IN ({$houses}) AND amount_paisa > 0"],
            // The kinds of batch 44: somebody was not there (coaching centre).
            'edu_messages_words_check' => ['edu_messages', "house IN ({$houses}) AND kind IN ({$messages}) AND state IN ('sending', 'sent', 'failed')"],
        ];

        foreach ($checks as $name => [$table, $check]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$check})");
        }

        DB::statement('DROP INDEX IF EXISTS edu_charges_month_once');
        DB::statement("CREATE UNIQUE INDEX edu_charges_month_once ON edu_charges (student_id, head_id, {$slot}, month) WHERE month IS NOT NULL AND voided_at IS NULL");
        DB::statement('DROP INDEX IF EXISTS edu_charges_ask_once');
        DB::statement("CREATE UNIQUE INDEX edu_charges_ask_once ON edu_charges (student_id, head_id, {$slot}, ask_key) WHERE ask_key IS NOT NULL AND voided_at IS NULL");
    }
};
