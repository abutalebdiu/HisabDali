<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M29.02 Prices a person follows, and when to hear of them. seen_* is the
 * price the person knows: what was there when the watch began, later what
 * the last news said. Sums are "milli" (MarketPrices\Support\PriceUnits).
 * Added by hand (batch 25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_watches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            // The place of this business is the area when no market is chosen.
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('price_subject_id')->constrained('price_subjects')->cascadeOnDelete();
            $table->foreignUuid('price_market_id')->nullable()->constrained('price_markets')->cascadeOnDelete();
            $table->boolean('news_on')->default(true);
            // News when the price moved by so many percent.
            $table->smallInteger('percent')->default(10);
            // News when it reaches one of these; the unit they were typed in.
            $table->bigInteger('above_milli')->nullable();
            $table->bigInteger('below_milli')->nullable();
            $table->string('unit', 10);
            // It stands there already: no more news until it was on the other side again.
            $table->boolean('above_hit')->default(false);
            $table->boolean('below_hit')->default(false);
            $table->string('seen_kind', 10)->nullable();
            $table->string('seen_area', 10)->nullable();
            $table->date('seen_day')->nullable();
            $table->bigInteger('seen_milli')->nullable();
            $table->timestamp('told_at')->nullable();
            $table->timestamps();

            $table->index(['news_on', 'user_id']);
            $table->index('business_id');
            $table->index('price_subject_id');
            $table->index('price_market_id');
        });

        DB::statement('create unique index price_watches_once on price_watches (user_id, business_id, price_subject_id, price_market_id) nulls not distinct');
    }

    public function down(): void
    {
        Schema::dropIfExists('price_watches');
    }
};
