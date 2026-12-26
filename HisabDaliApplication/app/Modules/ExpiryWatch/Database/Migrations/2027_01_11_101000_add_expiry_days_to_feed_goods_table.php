<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M60.04 How many days before the day on the packet the shop wants to hear of this one good; empty = the days of its kind. Written by hand (batch 37). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feed_goods', function (Blueprint $table) {
            $table->smallInteger('expiry_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feed_goods', fn (Blueprint $table) => $table->dropColumn('expiry_days'));
    }
};
