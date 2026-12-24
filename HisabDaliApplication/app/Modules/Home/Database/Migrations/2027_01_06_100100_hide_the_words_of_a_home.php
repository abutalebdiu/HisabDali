<?php

use App\Modules\Home\Support\HomeWords;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M52 The words beside entries of a person's or a family's book are kept
 * encrypted (Home\Support\HomeWords). An encrypted value is longer than what
 * was typed, so the columns become text; the forms still limit what is
 * typed. What homes have written so far is encrypted here. Added by hand
 * (batch 32).
 */
return new class extends Migration
{
    private const LENGTHS = ['vouchers' => ['notes' => 500, 'reversal_reason' => 250], 'voucher_lines' => ['description' => 200], 'ledger_entries' => ['description' => 250, 'reason' => 250], 'ledger_lines' => ['description' => 200]];

    public function up(): void
    {
        foreach (self::LENGTHS as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach (array_keys($columns) as $column) {
                    $t->text($column)->nullable()->change();
                }
            });
        }

        HomeWords::convert(true, array_keys(self::LENGTHS));
    }

    public function down(): void
    {
        HomeWords::convert(false, array_keys(self::LENGTHS));

        foreach (self::LENGTHS as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column => $length) {
                    $t->string($column, $length)->nullable()->change();
                }
            });
        }
    }
};
