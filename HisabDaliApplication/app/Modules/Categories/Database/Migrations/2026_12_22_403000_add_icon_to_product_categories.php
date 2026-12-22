<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M16.01 The small picture (an emoji) beside a category's name on the shop
 * pages. Categories already there get theirs here; the seeder gives it to
 * the ones it adds. Added by hand (batch 12).
 */
return new class extends Migration
{
    private const ICONS = [
        'grocery' => '🛒', 'drinks' => '🥤', 'personal_care' => '🧴', 'clothing' => '👗', 'electronics' => '🔌',
        'hardware' => '🔨', 'stationery' => '📚', 'spare_parts' => '⚙️', 'medicine' => '💊', 'fertilizer' => '🧪',
        'seed' => '🌱', 'pesticide' => '🐛', 'feed' => '🌾', 'service' => '🛠️', 'other' => '🛍️',
    ];

    public function up(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->string('icon', 16)->nullable();
        });

        foreach (self::ICONS as $key => $icon) {
            DB::table('product_categories')->where('key', $key)->update(['icon' => $icon]);
        }
    }

    public function down(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropColumn('icon');
        });
    }
};
