<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A ton at 88,333 taka is 88.333 a kilo, and sell_price has two decimals: the
 * counter asked 88,330 for that ton. The price as it was typed is kept beside
 * it: for how many base units, and how much. Empty: sell_price alone, as
 * before (batch 51). Only new, empty columns: quick on a big table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->bigInteger('sell_unit_paisa')->nullable();
            $table->decimal('sell_unit_factor', 18, 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('items', fn (Blueprint $table) => $table->dropColumn(['sell_unit_paisa', 'sell_unit_factor']));
    }
};
