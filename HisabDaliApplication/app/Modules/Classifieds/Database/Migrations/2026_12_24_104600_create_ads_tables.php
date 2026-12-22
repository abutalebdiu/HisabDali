<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.02, M80.03 Personal ads. ads is one ad of one person, from the first
 * words of a draft on; state says where it stands (Plan 07 §5) and
 * counted_at since when it takes one of the free places (§8). ad_photos are
 * its pictures on the private disk with two fingerprints of the file that was
 * sent, ad_photo_matches the pairs that stand in the ads of two different
 * people. Added by hand (batch 19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // AD-26-000001, one series for all of HisabDali; given when it is first sent.
            $table->string('number', 20)->nullable()->unique();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            // A "business ad": one of the person's own businesses.
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->foreignUuid('ad_category_id')->nullable()->constrained('ad_categories')->restrictOnDelete();
            $table->string('state', 10)->default('draft');

            $table->string('title', 70)->default('');
            $table->text('description')->nullable();
            // A key of the category's set of conditions.
            $table->string('condition', 30)->nullable();
            $table->unsignedBigInteger('price_paisa')->nullable();
            $table->string('price_type', 10)->default('total');
            $table->boolean('negotiable')->default(false);
            $table->boolean('exchange')->default(false);
            // One of the list, or what the poster wrote.
            $table->foreignUuid('ad_brand_id')->nullable()->constrained('ad_brands')->restrictOnDelete();
            $table->foreignUuid('ad_model_id')->nullable()->constrained('ad_models')->restrictOnDelete();
            $table->string('brand_name', 60)->nullable();
            $table->string('model_name', 80)->nullable();
            // The category's own fields: key => value.
            $table->jsonb('details')->default('{}');

            $table->string('district', 30)->nullable();
            $table->string('upazila', 60)->nullable();
            $table->string('area', 60)->nullable();

            $table->string('contact_name', 100)->nullable();
            $table->string('contact_mobile', 20)->nullable();
            // The number that passed its own code, when it is not the account's.
            $table->string('proved_mobile', 20)->nullable();
            $table->string('contact_mode', 10)->default('phone_chat');
            $table->boolean('whatsapp')->default(false);

            $table->unsignedSmallInteger('rules_version')->nullable();
            $table->timestamp('rules_agreed_at')->nullable();
            // A word an admin should look at first ("replica"), found when it was sent.
            $table->string('check_word', 100)->nullable();

            $table->timestamp('submitted_at')->nullable();
            // Since when it takes one of the free places, and of which group.
            $table->timestamp('counted_at')->nullable();
            $table->string('counted_group', 20)->nullable();
            $table->timestamp('live_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('admin_reason', 500)->nullable();
            $table->foreignUuid('admin_id')->nullable()->constrained('users')->nullOnDelete();
            // When the poster last wrote in it; old drafts are deleted by this.
            $table->timestamp('touched_at');
            $table->timestamps();

            $table->index(['user_id', 'state', 'touched_at']);
            $table->index(['state', 'submitted_at']);
            $table->index(['ad_category_id', 'state']);
            $table->index('business_id');
        });

        Schema::create('ad_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_id')->constrained('ads')->cascadeOnDelete();
            // The first one is the main picture.
            $table->unsignedSmallInteger('sort');
            $table->string('path', 200);
            $table->string('thumb_path', 200);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            // SHA-256 of the file as it was sent, and 64 bits of how it looks (null: too plain to tell).
            $table->char('file_hash', 64);
            $table->char('look_hash', 16)->nullable();
            // small, blurred, screenshot: a warning, never a refusal.
            $table->jsonb('warnings')->default('[]');
            $table->timestamp('created_at');

            $table->index(['ad_id', 'sort']);
            $table->index('file_hash');
        });

        Schema::create('ad_photo_matches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The later picture and the one that was there before.
            $table->foreignUuid('ad_photo_id')->constrained('ad_photos')->cascadeOnDelete();
            $table->foreignUuid('earlier_photo_id')->constrained('ad_photos')->cascadeOnDelete();
            $table->boolean('exact');
            $table->unsignedSmallInteger('distance');
            $table->timestamp('created_at');

            $table->unique(['ad_photo_id', 'earlier_photo_id']);
            $table->index('earlier_photo_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ads ADD CONSTRAINT ads_state_check CHECK (state IN ('draft', 'review', 'fix', 'live', 'sold', 'closed', 'expired', 'rejected'))");
            DB::statement("ALTER TABLE ads ADD CONSTRAINT ads_price_check CHECK (price_type IN ('total', 'per_month', 'from') AND (price_paisa IS NULL OR price_paisa > 0))");
            DB::statement("ALTER TABLE ads ADD CONSTRAINT ads_contact_check CHECK (contact_mode IN ('phone_chat', 'chat'))");
            DB::statement("ALTER TABLE ads ADD CONSTRAINT ads_details_check CHECK (jsonb_typeof(details) = 'object')");
            // Whatever left the draft state is whole.
            DB::statement("ALTER TABLE ads ADD CONSTRAINT ads_whole_check CHECK (state = 'draft' OR (number IS NOT NULL AND ad_category_id IS NOT NULL AND title <> '' AND price_paisa IS NOT NULL AND district IS NOT NULL AND submitted_at IS NOT NULL AND counted_at IS NOT NULL))");
            DB::statement("ALTER TABLE ad_photos ADD CONSTRAINT ad_photos_look_check CHECK (look_hash IS NULL OR look_hash ~ '^[0-9a-f]{16}$')");
            DB::statement('ALTER TABLE ad_photo_matches ADD CONSTRAINT ad_photo_matches_two_check CHECK (ad_photo_id <> earlier_photo_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_photo_matches');
        Schema::dropIfExists('ad_photos');
        Schema::dropIfExists('ads');
    }
};
