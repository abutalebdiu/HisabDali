<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M75.01, M75.02, M75.04 What a place of a private tutor needs more than a
 * batch: on which day of the month its fee is given, for the month that runs
 * or the one that is over, and whether a kind word may go out on that day.
 * And what is agreed for one student may be a sum of his own (more or less
 * than the others at the place pay). Added by hand (batch 44).
 */
return new class extends Migration
{
    private const OLD = "(kind = 'takes' AND percent IS NULL AND amount_paisa IS NULL AND why IS NULL) OR (kind = 'discount' AND why IS NOT NULL AND ((percent IS NULL) <> (amount_paisa IS NULL)) AND COALESCE(percent, 1) BETWEEN 1 AND 100 AND COALESCE(amount_paisa, 1) > 0)";

    public function up(): void
    {
        Schema::table('edu_batches', function (Blueprint $table) {
            // Only of a tutor; empty for a coaching centre, which has one day for all (FeeSettings).
            $table->unsignedSmallInteger('due_day')->nullable();
            // ahead: the month is paid in that month; after: in the next one.
            $table->string('pays', 6)->nullable();
            // Counts only while the tutor switched the reminder on at all (EduMessages).
            $table->boolean('remind')->default(true);
        });
        Schema::table('edu_fee_terms', function (Blueprint $table) {
            // Only at this place; null = wherever he pays this fee.
            $table->foreignUuid('group_id')->nullable()->constrained('edu_groups')->cascadeOnDelete();
        });
        $this->check(self::OLD." OR (kind = 'own' AND percent IS NULL AND amount_paisa >= 0 AND group_id IS NOT NULL AND (why IS NULL OR (why = 'part' AND until_month = from_month) OR (why = 'pause' AND amount_paisa = 0)))");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE edu_batches ADD CONSTRAINT edu_batches_due_check CHECK ((due_day IS NULL AND pays IS NULL) OR (due_day BETWEEN 1 AND 28 AND pays IN ('ahead', 'after')))");
        }
    }

    public function down(): void
    {
        // The older version knows no sum of one's own.
        DB::table('edu_fee_terms')->where('kind', 'own')->delete();
        $this->check(self::OLD);
        Schema::table('edu_fee_terms', fn (Blueprint $table) => $table->dropConstrainedForeignId('group_id'));

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE edu_batches DROP CONSTRAINT IF EXISTS edu_batches_due_check');
        }

        Schema::table('edu_batches', fn (Blueprint $table) => $table->dropColumn(['due_day', 'pays', 'remind']));
    }

    private function check(string $kinds): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE edu_fee_terms DROP CONSTRAINT IF EXISTS edu_fee_terms_check');
            DB::statement("ALTER TABLE edu_fee_terms ADD CONSTRAINT edu_fee_terms_check CHECK (({$kinds}) AND (until_month IS NULL OR until_month >= from_month))");
        }
    }
};
