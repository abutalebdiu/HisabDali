<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M26.06 The list of tables of "books and stock" was near its 1,000 letters. Added by hand (batch 22). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_classes', fn (Blueprint $table) => $table->string('tables', 2000)->nullable()->change());
    }

    public function down(): void
    {
        // A longer list would not fit any more: it is cut at a whole name.
        DB::table('data_classes')->whereRaw('length(tables) > 1000')->update(['tables' => DB::raw("regexp_replace(left(tables, 1000), ',[^,]*$', '')")]);
        Schema::table('data_classes', fn (Blueprint $table) => $table->string('tables', 1000)->nullable()->change());
    }
};
