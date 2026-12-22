<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M15.14 Categories of big things (vehicles, big machines): their listings
 * never go into the bag; the buyer calls, writes or comes to see. The admin
 * ticks others at /admin/categories. Added by hand (batch 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->boolean('is_big')->default(false);
        });

        DB::table('product_categories')->where('key', 'vehicles')->update(['is_big' => true]);
    }

    public function down(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropColumn('is_big');
        });
    }
};
