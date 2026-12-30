<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M13.07 Goods that come back ask what was put right on their item since (CameBack, batch 46): one look at this index. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cost_adjustments', fn (Blueprint $table) => $table->index(['item_id', 'kind']));
    }

    public function down(): void
    {
        Schema::table('cost_adjustments', fn (Blueprint $table) => $table->dropIndex(['item_id', 'kind']));
    }
};
