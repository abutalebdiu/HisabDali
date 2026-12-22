<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M20.03 Verified reviews. shop_reviews is what a buyer thinks of one line of
 * an order they got: one per line, by the database too. Nothing is ever
 * deleted from it: HisabDali can only hide one, with a reason that is shown
 * in its place. shop_review_versions keeps what stood there before the
 * buyer changed it. seller_ratings is the three stars for the seller, once
 * for each seller's part. rating_sums are the added figures of a product
 * (online_listing_id) and of a whole shop (without one), written only by
 * RatingSums. review_reminder_stops: who does not want to be reminded.
 * Added by hand (batch 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->constrained('seller_orders')->cascadeOnDelete();
            $table->foreignUuid('seller_order_line_id')->unique()->constrained('seller_order_lines')->cascadeOnDelete();
            $table->foreignUuid('online_listing_id')->constrained('online_listings')->restrictOnDelete();
            // The account; none for a visitor (the order's own browser, OrderAccess).
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            // What everybody sees of the person: the first name and the district.
            $table->string('shown_name', 60);
            $table->string('district', 40)->nullable();
            $table->unsignedSmallInteger('stars');
            $table->text('body')->nullable();
            $table->timestamp('written_at');
            $table->timestamp('changed_at')->nullable();
            // The seller's one answer.
            $table->text('answer')->nullable();
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            // The seller asked HisabDali to look at it, once: open, kept or hidden.
            $table->string('report_state', 10)->nullable();
            $table->string('report_reason', 20)->nullable();
            $table->string('report_note', 500)->nullable();
            $table->foreignUuid('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reported_at')->nullable();
            // HisabDali's last decision; hidden_reason only while it is hidden.
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 20)->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['online_listing_id', 'written_at']);
            $table->index(['business_id', 'written_at']);
            $table->index('seller_order_id');
            $table->index('user_id');
            $table->index(['report_state', 'reported_at']);
        });

        Schema::create('shop_review_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_review_id')->constrained('shop_reviews')->cascadeOnDelete();
            $table->unsignedSmallInteger('stars');
            $table->text('body')->nullable();
            $table->unsignedSmallInteger('photos')->default(0);
            // When that text was written; it stood until created_at.
            $table->timestamp('written_at');
            $table->timestamp('created_at');

            $table->index(['shop_review_id', 'created_at']);
        });

        Schema::create('shop_review_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_review_id')->constrained('shop_reviews')->cascadeOnDelete();
            $table->string('path', 200);
            $table->string('thumb_path', 200);
            $table->unsignedSmallInteger('sort');
            $table->timestamp('created_at');

            $table->index(['shop_review_id', 'sort']);
        });

        Schema::create('seller_ratings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->unique()->constrained('seller_orders')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('as_described');
            $table->unsignedSmallInteger('sending');
            $table->unsignedSmallInteger('talking');
            $table->timestamps();

            $table->index('business_id');
            $table->index('user_id');
        });

        Schema::create('rating_sums', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('online_listing_id')->nullable()->unique()->constrained('online_listings')->cascadeOnDelete();
            // Reviews whose stars count, the sum of the stars, and how many gave one to five.
            $table->unsignedInteger('reviews')->default(0);
            $table->unsignedInteger('stars')->default(0);
            foreach (range(1, 5) as $n) {
                $table->unsignedInteger('s'.$n)->default(0);
            }
            $table->unsignedInteger('hidden')->default(0);
            // Only for the shop: the stars for the seller.
            $table->unsignedInteger('ratings')->default(0);
            $table->unsignedInteger('as_described')->default(0);
            $table->unsignedInteger('sending')->default(0);
            $table->unsignedInteger('talking')->default(0);
            $table->timestamps();
        });

        Schema::create('review_reminder_stops', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE shop_reviews ADD CONSTRAINT shop_reviews_stars_check CHECK (stars BETWEEN 1 AND 5)');
            DB::statement("ALTER TABLE shop_reviews ADD CONSTRAINT shop_reviews_report_check CHECK (report_state IS NULL OR (report_state IN ('open', 'kept', 'hidden') AND report_reason IS NOT NULL AND reported_at IS NOT NULL))");
            // Never hidden without a reason.
            DB::statement('ALTER TABLE shop_reviews ADD CONSTRAINT shop_reviews_hidden_check CHECK ((hidden_at IS NULL) = (hidden_reason IS NULL) AND (hidden_at IS NULL OR decision_note IS NOT NULL))');
            DB::statement('ALTER TABLE shop_reviews ADD CONSTRAINT shop_reviews_answer_check CHECK ((answer IS NULL) = (answered_at IS NULL))');
            DB::statement('ALTER TABLE seller_ratings ADD CONSTRAINT seller_ratings_stars_check CHECK (as_described BETWEEN 1 AND 5 AND sending BETWEEN 1 AND 5 AND talking BETWEEN 1 AND 5)');
            DB::statement('CREATE UNIQUE INDEX rating_sums_shop_unique ON rating_sums (business_id) WHERE online_listing_id IS NULL');
        }
    }

    public function down(): void
    {
        foreach (['review_reminder_stops', 'rating_sums', 'seller_ratings', 'shop_review_photos', 'shop_review_versions', 'shop_reviews'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
