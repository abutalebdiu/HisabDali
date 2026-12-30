<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M85.04 What an arotdar took off beside his commission (ice, labour, toll, carriage), of one sale. Written only by Trades. Added by hand (batch 47). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('livestock_trades', fn (Blueprint $table) => $table->bigInteger('kept_paisa')->default(0));

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE livestock_trades ADD CONSTRAINT livestock_trades_kept_check CHECK (kept_paisa >= 0)');
        }
    }

    public function down(): void
    {
        Schema::table('livestock_trades', fn (Blueprint $table) => $table->dropColumn('kept_paisa'));
    }
};
