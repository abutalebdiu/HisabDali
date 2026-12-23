<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M79.10 What is kept back from a salary for somebody else (tax, the
 * employee's part of the provident fund): part of what the salary costs,
 * unlike a cut, and not paid to the person now. net = gross - cut -
 * advance - kept. Added by hand (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['pay_runs', 'pay_lines'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->bigInteger('kept_paisa')->default(0));
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pay_lines DROP CONSTRAINT IF EXISTS pay_lines_sum_check');
            DB::statement('ALTER TABLE pay_lines ADD CONSTRAINT pay_lines_sum_check CHECK (gross_paisa >= 0 AND cut_paisa >= 0 AND advance_paisa >= 0 AND kept_paisa >= 0 AND net_paisa >= 0 AND net_paisa = gross_paisa - cut_paisa - advance_paisa - kept_paisa)');
        }
    }

    public function down(): void
    {
        // The older rule knows only cuts: what was kept is counted there, so the net of every line stays right.
        foreach (['pay_runs', 'pay_lines'] as $name) {
            DB::table($name)->where('kept_paisa', '>', 0)->update(['cut_paisa' => DB::raw('cut_paisa + kept_paisa'), 'kept_paisa' => 0]);
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pay_lines DROP CONSTRAINT IF EXISTS pay_lines_sum_check');
        }

        foreach (['pay_runs', 'pay_lines'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('kept_paisa'));
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pay_lines ADD CONSTRAINT pay_lines_sum_check CHECK (gross_paisa >= 0 AND cut_paisa >= 0 AND advance_paisa >= 0 AND net_paisa >= 0 AND net_paisa = gross_paisa - cut_paisa - advance_paisa)');
        }
    }
};
