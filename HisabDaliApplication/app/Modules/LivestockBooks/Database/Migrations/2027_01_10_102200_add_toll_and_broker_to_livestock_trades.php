<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M59.01 Toll of the haat and broker of a purchase or sale of animals, paid by oneself beside the carriage. Written only by Trades. Added by hand (batch 36). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('livestock_trades', function (Blueprint $table) {
            $table->bigInteger('toll_paisa')->default(0);
            $table->bigInteger('broker_paisa')->default(0);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE livestock_trades ADD CONSTRAINT livestock_trades_haat_check CHECK (toll_paisa >= 0 AND broker_paisa >= 0)');
        }
    }

    public function down(): void
    {
        Schema::table('livestock_trades', fn (Blueprint $table) => $table->dropColumn(['toll_paisa', 'broker_paisa']));
    }
};
