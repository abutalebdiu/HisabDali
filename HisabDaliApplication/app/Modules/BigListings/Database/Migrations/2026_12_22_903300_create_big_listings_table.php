<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M15.14 Vehicles and big machines. Such a listing is an online_listings row
 * of kind "big" (name, words, photos, states and the admin's look are the
 * same) with its own facts here: no stock is counted and it has no rows to
 * order. The registration number is encrypted; registration_shown is its
 * first part only, the one thing any page prints. on_since, shown_until and
 * paid_days say how long it may stay in the shop (BigTerms). Listings that
 * stood in the category "vehicles" before become big ones. Added by hand
 * (batch 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_listings', function (Blueprint $table) {
            $table->string('kind', 10)->default('item');
            $table->index(['kind', 'status']);
        });

        Schema::create('big_listings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('online_listing_id')->unique()->constrained('online_listings')->cascadeOnDelete();
            $table->foreignUuid('big_kind_id')->constrained('big_kinds')->restrictOnDelete();
            $table->foreignUuid('big_brand_id')->nullable()->constrained('big_brands')->restrictOnDelete();
            // A brand that is not on the list.
            $table->string('brand_text', 60)->nullable();
            $table->string('model', 80)->nullable();
            $table->smallInteger('made_year')->nullable();
            $table->integer('km')->nullable();
            $table->string('fuel', 10)->nullable();
            $table->string('condition', 12)->nullable();
            // yes, no, or none (this thing has no such paper).
            $table->string('registration', 5)->default('none');
            $table->text('registration_no')->nullable();
            $table->string('registration_shown', 60)->nullable();
            $table->string('fitness', 5)->default('none');
            $table->date('fitness_until')->nullable();
            $table->string('tax_token', 5)->default('none');
            $table->date('tax_until')->nullable();
            // fixed, talk (a price to talk about), ask (no price is shown).
            $table->string('price_kind', 10)->default('fixed');
            $table->bigInteger('price_paisa')->nullable();
            // The product in the books it is sold as; may be one without counted stock.
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->string('call_mobile', 20)->nullable();
            // When and where it can be seen; no days = every day.
            $table->jsonb('view_days')->nullable();
            $table->string('view_from', 5)->default('10:00');
            $table->string('view_to', 5)->default('18:00');
            $table->string('view_place', 200)->nullable();
            // Days paid for that have not begun yet.
            $table->integer('paid_days')->default(0);
            $table->timestamp('on_since')->nullable();
            // No date while on_since is there: without end.
            $table->timestamp('shown_until')->nullable();
            $table->timestamp('end_told_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->unsignedInteger('calls')->default(0);
            // Kind, brand and model in both languages, small letters, for the search.
            $table->string('search_words', 400)->default('');
            $table->timestamps();

            $table->index('business_id');
            $table->index(['big_kind_id', 'big_brand_id']);
            $table->index('made_year');
            $table->index('shown_until');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE online_listings ADD CONSTRAINT online_listings_kind_check CHECK (kind IN ('item', 'big'))");
            DB::statement('ALTER TABLE online_listings DROP CONSTRAINT IF EXISTS online_listings_hold_check');
            DB::statement("ALTER TABLE online_listings ADD CONSTRAINT online_listings_hold_check CHECK (hold_reason IS NULL OR hold_reason IN ('item', 'price', 'stock', 'rule', 'fee', 'ended'))");
            DB::statement("ALTER TABLE big_listings ADD CONSTRAINT big_listings_condition_check CHECK (condition IS NULL OR condition IN ('new', 'recondition', 'used'))");
            DB::statement("ALTER TABLE big_listings ADD CONSTRAINT big_listings_papers_check CHECK (registration IN ('yes', 'no', 'none') AND fitness IN ('yes', 'no', 'none') AND tax_token IN ('yes', 'no', 'none'))");
            DB::statement("ALTER TABLE big_listings ADD CONSTRAINT big_listings_price_check CHECK (price_kind IN ('fixed', 'talk', 'ask') AND (price_paisa IS NULL OR price_paisa > 0) AND (price_kind <> 'ask' OR price_paisa IS NULL))");
            DB::statement('ALTER TABLE big_listings ADD CONSTRAINT big_listings_figures_check CHECK (paid_days >= 0 AND (km IS NULL OR km >= 0) AND view_from < view_to)');
        }

        $this->adopt();
    }

    public function down(): void
    {
        // One without rows to order cannot stand in the shop as an ordinary product.
        DB::table('online_listings')->where('kind', 'big')->whereIn('status', ['live', 'in_review'])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('online_listing_variants')->whereColumn('online_listing_variants.online_listing_id', 'online_listings.id'))
            ->update(['status' => 'paused', 'hold_reason' => null]);
        DB::table('online_listings')->whereIn('hold_reason', ['fee', 'ended'])->update(['hold_reason' => 'rule']);
        Schema::dropIfExists('big_listings');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE online_listings DROP CONSTRAINT IF EXISTS online_listings_kind_check');
            DB::statement('ALTER TABLE online_listings DROP CONSTRAINT IF EXISTS online_listings_hold_check');
            DB::statement("ALTER TABLE online_listings ADD CONSTRAINT online_listings_hold_check CHECK (hold_reason IS NULL OR hold_reason IN ('item', 'price', 'stock', 'rule'))");
        }

        Schema::table('online_listings', function (Blueprint $table) {
            $table->dropIndex(['kind', 'status']);
            $table->dropColumn('kind');
        });
    }

    /** What the sellers put under a category of big things until now, as BigListings::adopt() does later. */
    private function adopt(): void
    {
        $categories = DB::table('product_categories as c')->leftJoin('product_categories as p', 'p.id', '=', 'c.parent_id')
            ->where(fn ($q) => $q->where('c.is_big', true)->orWhere('p.is_big', true))->pluck('c.id')->all();
        $other = DB::table('big_kinds')->where('key', 'other')->value('id');

        foreach (DB::table('online_listings')->whereIn('category_id', $categories)->get(['id', 'business_id', 'price_paisa', 'status', 'live_at']) as $listing) {
            DB::table('big_listings')->insert([
                'id' => (string) Str::uuid7(), 'business_id' => $listing->business_id, 'online_listing_id' => $listing->id, 'big_kind_id' => $other,
                'price_kind' => $listing->price_paisa === null ? 'ask' : 'fixed', 'price_paisa' => $listing->price_paisa,
                'item_id' => DB::table('online_listing_variants')->where('online_listing_id', $listing->id)->orderBy('sort')->value('item_id'),
                // Those in the shop already stay without a fee.
                'on_since' => $listing->status === 'live' ? ($listing->live_at ?? now()) : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('online_listings')->where('id', $listing->id)->update(['kind' => 'big', 'sale_scope' => 'pickup']);
        }
    }
};
