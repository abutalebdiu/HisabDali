<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M16.05 Bargaining and bulk quotes. price_talks is what the seller allows
 * for one row of a listing: may its price be talked about, from which
 * quantity, and the lowest price only the seller sees. price_offers is one
 * talk about a price (kind talk: one row) or one request for several goods
 * (kind quote); its lines hold the quantity and price that lie on the table
 * now, price_offer_steps every step with the figures of that moment and is
 * only added to. An agreed line is a right of that buyer: used once, before
 * valid_until. Added by hand (batch 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_talks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('online_listing_id')->constrained('online_listings')->cascadeOnDelete();
            $table->foreignUuid('online_listing_variant_id')->unique()->constrained('online_listing_variants')->cascadeOnDelete();
            $table->boolean('is_on')->default(false);
            $table->decimal('min_qty', 14, 3)->default(1);
            // Never shown to a buyer.
            $table->bigInteger('lowest_paisa')->nullable();
            // An offer at or over the lowest price is taken by itself.
            $table->boolean('auto_accept')->default(false);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'is_on']);
            $table->index('online_listing_id');
        });

        Schema::create('price_offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // OF-26-000001, one series for all of HisabDali.
            $table->string('number', 20)->unique();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('person_name', 100);
            $table->string('district', 30)->nullable();
            $table->string('upazila', 100)->nullable();
            $table->string('kind', 10);
            // The row a "talk" is about, so that one buyer has one at a time.
            $table->foreignUuid('online_listing_variant_id')->nullable()->constrained('online_listing_variants')->nullOnDelete();
            $table->string('state', 10)->default('open');
            $table->string('waits_on', 10)->nullable();
            // How often the buyer named a price.
            $table->unsignedSmallInteger('rounds')->default(1);
            // While open: until when the other side can answer. Agreed: until when it can be ordered at that price.
            $table->timestamp('valid_until');
            $table->timestamp('opened_at');
            $table->timestamp('agreed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_by', 10)->nullable();
            $table->foreignUuid('quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'state', 'waits_on']);
            $table->index(['user_id', 'state']);
            $table->index(['state', 'valid_until']);
        });

        Schema::create('price_offer_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('price_offer_id')->constrained('price_offers')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignUuid('online_listing_variant_id')->nullable()->constrained('online_listing_variants')->nullOnDelete();
            $table->string('name', 200);
            $table->string('unit_label', 60)->nullable();
            // What the buyer wrote when it is not in the seller's list.
            $table->string('words', 300)->nullable();
            $table->decimal('qty', 14, 3)->nullable();
            // On the table now, for one unit; and what the shop asked for that quantity then.
            $table->bigInteger('rate_paisa')->nullable();
            $table->bigInteger('shop_rate_paisa')->nullable();
            $table->boolean('can_give')->default(true);
            $table->boolean('agreed')->default(false);
            $table->foreignUuid('seller_order_id')->nullable()->constrained('seller_orders')->nullOnDelete();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->unique(['price_offer_id', 'line_no']);
            $table->index('online_listing_variant_id');
            $table->index('seller_order_id');
        });

        Schema::create('price_offer_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('price_offer_id')->constrained('price_offers')->cascadeOnDelete();
            $table->unsignedSmallInteger('step_no');
            $table->string('side', 10);
            // asked, answered, countered, accepted, refused, withdrew, expired, ordered.
            $table->string('action', 20);
            // Quantity and price of each line at that moment.
            $table->jsonb('figures')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->unique(['price_offer_id', 'step_no']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE price_talks ADD CONSTRAINT price_talks_check CHECK (min_qty > 0 AND (lowest_paisa IS NULL OR lowest_paisa > 0) AND (NOT auto_accept OR lowest_paisa IS NOT NULL))');
            DB::statement("ALTER TABLE price_offers ADD CONSTRAINT price_offers_state_check CHECK (kind IN ('talk', 'quote') AND state IN ('open', 'agreed', 'refused', 'withdrawn', 'expired', 'done'))");
            DB::statement("ALTER TABLE price_offers ADD CONSTRAINT price_offers_waits_check CHECK ((state = 'open') = (waits_on IS NOT NULL) AND (waits_on IS NULL OR waits_on IN ('buyer', 'seller')) AND (state IN ('open', 'agreed')) = (closed_at IS NULL))");
            DB::statement('ALTER TABLE price_offer_lines ADD CONSTRAINT price_offer_lines_check CHECK ((qty IS NULL OR qty > 0) AND (rate_paisa IS NULL OR rate_paisa > 0) AND (NOT agreed OR (qty IS NOT NULL AND rate_paisa IS NOT NULL)) AND (used_at IS NULL OR agreed))');
            DB::statement("ALTER TABLE price_offer_steps ADD CONSTRAINT price_offer_steps_side_check CHECK (side IN ('buyer', 'seller', 'system'))");
            // One open talk of a buyer about a row, one open request to a shop, also when a page is sent twice at once.
            DB::statement("CREATE UNIQUE INDEX price_offers_talk_unique ON price_offers (user_id, online_listing_variant_id) WHERE kind = 'talk' AND state = 'open'");
            DB::statement("CREATE UNIQUE INDEX price_offers_quote_unique ON price_offers (user_id, business_id) WHERE kind = 'quote' AND state = 'open'");
        }
    }

    public function down(): void
    {
        foreach (['price_offer_steps', 'price_offer_lines', 'price_offers', 'price_talks'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
