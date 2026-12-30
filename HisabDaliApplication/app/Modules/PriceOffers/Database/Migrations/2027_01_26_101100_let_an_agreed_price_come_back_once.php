<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M16.05 When an agreed price came back to the buyer after its order was called off: only once (batch 51). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_offer_lines', fn (Blueprint $table) => $table->timestamp('back_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('price_offer_lines', fn (Blueprint $table) => $table->dropColumn('back_at'));
    }
};
