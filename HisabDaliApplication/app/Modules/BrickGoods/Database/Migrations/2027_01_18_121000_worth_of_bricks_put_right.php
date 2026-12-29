<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M72.04 A cost of the season taken back after its bricks were sorted: a
 * sorting keeps out of what its worth was worked out (basis) and by how much
 * that was put right since; the stock engine keeps a change of value without
 * a change of quantity (batch 44).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brick_sortings', function (Blueprint $table) {
            // {total, good, late: {voucher: paisa}, gone: {voucher: {worth, paisa}}}; null: the kiln's own figure, or sorted before batch 44.
            $table->jsonb('basis')->nullable();
            // Signed: less than nothing when the bricks lost worth.
            $table->bigInteger('put_right_paisa')->default(0);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE cost_adjustments DROP CONSTRAINT IF EXISTS cost_adjustments_kind_check');
            DB::statement("ALTER TABLE cost_adjustments ADD CONSTRAINT cost_adjustments_kind_check CHECK (kind IN ('harvest_true_up', 'shortage_revaluation', 'worth_put_right'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE cost_adjustments DROP CONSTRAINT IF EXISTS cost_adjustments_kind_check');
            // Rows that are there stay: they belong to entries of the books.
            DB::statement("ALTER TABLE cost_adjustments ADD CONSTRAINT cost_adjustments_kind_check CHECK (kind IN ('harvest_true_up', 'shortage_revaluation')) NOT VALID");
        }

        Schema::table('brick_sortings', fn (Blueprint $table) => $table->dropColumn(['basis', 'put_right_paisa']));
    }
};
