<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.15 Kept searches of the ads. ad_searches holds a search twice: as it
 * stands in the address (query), to open the list again, and taken apart in
 * columns, so that one statement of the database can lay all new ads beside
 * all searches. ad_search_hits says which new ad fitted which search and
 * whether the person was told. ads.search_live_at is the going live that the
 * searches have seen: while it differs from live_at, the ad is new to them.
 * Added by hand (batch 24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_searches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 80);
            // The address of the list without its category, and what makes two searches of one person the same.
            $table->jsonb('query');
            $table->string('query_hash', 40);
            $table->foreignUuid('ad_category_id')->nullable()->constrained('ad_categories')->cascadeOnDelete();
            // Cleaned words that all must be found; keys of districts, empty = the whole country.
            $table->jsonb('words')->default('[]');
            $table->jsonb('districts')->default('[]');
            $table->string('upazila', 80)->nullable();
            $table->unsignedBigInteger('min_paisa')->nullable();
            $table->unsignedBigInteger('max_paisa')->nullable();
            $table->string('given_by', 10)->nullable();
            $table->boolean('verified')->default(false);
            $table->string('condition', 40)->nullable();
            $table->string('brand', 120)->nullable();
            $table->string('model', 120)->nullable();
            // Fields of the category: chosen values, and figures from and to.
            $table->jsonb('same')->default('{}');
            $table->jsonb('ranges')->default('{}');
            $table->boolean('is_on')->default(true);
            // now: in the next minutes, several ads together; daily: once a day.
            $table->string('how', 10)->default('now');
            $table->boolean('with_sms')->default(false);
            // Ads that went live from then on count: when it was kept, or switched on again.
            $table->timestamp('from_at');
            $table->timestamp('visited_at');
            $table->timestamp('warned_at')->nullable();
            // It ended by itself because nobody came.
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('told_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'query_hash']);
            $table->index('ad_category_id');
            $table->index(['is_on', 'visited_at']);
        });

        Schema::create('ad_search_hits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_search_id')->constrained('ad_searches')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->timestamp('found_at');
            // Settled: told, or nothing to tell any more.
            $table->timestamp('told_at')->nullable();

            $table->unique(['ad_search_id', 'ad_id']);
            $table->index(['user_id', 'ad_id']);
            $table->index('ad_id');
            $table->index('found_at');
        });

        Schema::table('ads', function (Blueprint $table) {
            $table->timestamp('search_live_at')->nullable();
        });

        // What is live today is no news to anybody.
        DB::table('ads')->whereNotNull('live_at')->update(['search_live_at' => DB::raw('live_at')]);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ad_searches ADD CONSTRAINT ad_searches_shape_check CHECK (jsonb_typeof(query) = 'object' AND jsonb_typeof(words) = 'array' AND jsonb_typeof(districts) = 'array' AND jsonb_typeof(same) = 'object' AND jsonb_typeof(ranges) = 'object')");
            DB::statement("ALTER TABLE ad_searches ADD CONSTRAINT ad_searches_how_check CHECK (how IN ('now', 'daily') AND (given_by IS NULL OR given_by IN ('person', 'business')))");
            // One without a category and without words would be every ad there is.
            DB::statement("ALTER TABLE ad_searches ADD CONSTRAINT ad_searches_narrow_check CHECK (ad_category_id IS NOT NULL OR words <> '[]'::jsonb)");
            DB::statement('ALTER TABLE ad_searches ADD CONSTRAINT ad_searches_ended_check CHECK (ended_at IS NULL OR NOT is_on)');
            DB::statement('CREATE INDEX ad_search_hits_waiting_index ON ad_search_hits (user_id, found_at) WHERE told_at IS NULL');
            DB::statement("CREATE INDEX ads_new_to_searches_index ON ads (live_at) WHERE state = 'live' AND search_live_at IS DISTINCT FROM live_at");
        }
    }

    public function down(): void
    {
        DB::getDriverName() === 'pgsql' && DB::statement('DROP INDEX IF EXISTS ads_new_to_searches_index');
        Schema::table('ads', fn (Blueprint $table) => $table->dropColumn('search_live_at'));
        Schema::dropIfExists('ad_search_hits');
        Schema::dropIfExists('ad_searches');
    }
};
