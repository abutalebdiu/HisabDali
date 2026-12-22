<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The financial records are in more tables than 300 letters can name. Added by hand (batch 15). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_classes', fn (Blueprint $table) => $table->string('tables', 1000)->nullable()->change());
    }

    public function down(): void
    {
        // Back to 300: only whole names that fit.
        DB::statement("UPDATE data_classes SET tables = regexp_replace(left(tables, 300), ',[^,]*$', '') WHERE length(tables) > 300");
        Schema::table('data_classes', fn (Blueprint $table) => $table->string('tables', 300)->nullable()->change());
    }
};
