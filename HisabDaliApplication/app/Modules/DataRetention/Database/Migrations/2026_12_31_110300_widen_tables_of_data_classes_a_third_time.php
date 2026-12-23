<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M26.06: with the tables of batch 26 the class of the books no longer fits into 2000 signs. Added by hand (batch 26). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_classes', fn (Blueprint $table) => $table->string('tables', 4000)->nullable()->change());
    }

    public function down(): void
    {
        // A longer list would not fit any more: it is cut at a whole name.
        DB::table('data_classes')->whereRaw('length(tables) > 2000')->update(['tables' => DB::raw("regexp_replace(left(tables, 2000), ',[^,]*$', '')")]);
        Schema::table('data_classes', fn (Blueprint $table) => $table->string('tables', 2000)->nullable()->change());
    }
};
