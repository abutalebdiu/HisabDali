<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M21.02 Offers. shop_campaigns are the fairs of the admin (made with
 * "php artisan hisab:crud shop_campaigns"), shop_offers what a seller takes
 * off the price from a first to a last day, shop_offer_listings the products
 * of an offer that is not for all of them. seller_order_lines remember the
 * price before the offer, the offer, and what a coupon took off one unit
 * (M21.01), so the report and the bill can say it. Added by hand (batch 18).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_campaigns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title_bn', 100);
            $table->string('title_en', 100);
            $table->string('text_bn', 160)->nullable();
            $table->string('text_en', 160)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->integer('min_percent')->default(5);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'starts_on', 'ends_on']);
        });

        Schema::create('shop_offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('kind', 10);
            // Percent in hundredths, or paisa off one unit.
            $table->integer('percent_bp')->nullable();
            $table->bigInteger('off_paisa')->nullable();
            $table->string('scope', 10)->default('listings');
            $table->date('starts_on');
            // The last day it counts, in Dhaka.
            $table->date('ends_on');
            $table->foreignUuid('shop_campaign_id')->nullable()->constrained('shop_campaigns')->restrictOnDelete();
            $table->timestamp('stopped_at')->nullable();
            $table->string('stopped_side', 10)->nullable();
            $table->string('stop_reason', 300)->nullable();
            // Prices kept on the listings were worked out again for the first day and after the last one.
            $table->timestamp('begun_at')->nullable();
            $table->timestamp('over_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'ends_on']);
            $table->index(['starts_on', 'ends_on']);
            $table->index('shop_campaign_id');
        });

        Schema::create('shop_offer_listings', function (Blueprint $table) {
            $table->foreignUuid('shop_offer_id')->constrained('shop_offers')->cascadeOnDelete();
            $table->foreignUuid('online_listing_id')->constrained('online_listings')->cascadeOnDelete();

            $table->primary(['shop_offer_id', 'online_listing_id']);
            $table->index('online_listing_id');
        });

        Schema::table('seller_order_lines', function (Blueprint $table) {
            // The price of one before the offer and the coupon; empty where there was neither.
            $table->bigInteger('before_paisa')->nullable();
            $table->foreignUuid('shop_offer_id')->nullable()->constrained('shop_offers')->nullOnDelete();
            $table->bigInteger('coupon_off_paisa')->default(0);
            $table->index('shop_offer_id');
        });

        Schema::table('online_listing_variants', function (Blueprint $table) {
            // The usual price beside price_now_paisa, which follows today's offer; worked out by ListingRefresh.
            $table->bigInteger('price_before_paisa')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE shop_campaigns ADD CONSTRAINT shop_campaigns_check CHECK (ends_on >= starts_on AND min_percent BETWEEN 1 AND 100)');
            DB::statement("ALTER TABLE shop_offers ADD CONSTRAINT shop_offers_check CHECK (scope IN ('all', 'listings') AND ends_on >= starts_on AND ((kind = 'percent' AND percent_bp BETWEEN 1 AND 9999 AND off_paisa IS NULL) OR (kind = 'amount' AND off_paisa > 0 AND percent_bp IS NULL)))");
            DB::statement("ALTER TABLE shop_offers ADD CONSTRAINT shop_offers_stop_check CHECK ((stopped_at IS NULL) = (stopped_side IS NULL) AND (stopped_side IS NULL OR stopped_side IN ('seller', 'admin')))");
            DB::statement('ALTER TABLE seller_order_lines ADD CONSTRAINT seller_order_lines_before_check CHECK (coupon_off_paisa >= 0 AND (before_paisa IS NULL OR before_paisa > 0))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE seller_order_lines DROP CONSTRAINT IF EXISTS seller_order_lines_before_check');
        }

        Schema::table('seller_order_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shop_offer_id');
            $table->dropColumn(['before_paisa', 'coupon_off_paisa']);
        });

        // Prices of the lists go back to the usual ones.
        DB::table('online_listing_variants')->whereNotNull('price_before_paisa')->update(['price_now_paisa' => DB::raw('price_before_paisa')]);
        Schema::table('online_listing_variants', fn (Blueprint $table) => $table->dropColumn('price_before_paisa'));

        foreach (['shop_offer_listings', 'shop_offers', 'shop_campaigns'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
