<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M15.14 Somebody wants to come and see a vehicle or machine. wanted_at is
 * the time they asked for, offered_at another one the seller gave, and
 * meets_at the one both said yes to. A visitor without an account opens
 * their page with view_key, which only their own link holds. Added by hand
 * (batch 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_viewings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('online_listing_id')->constrained('online_listings')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('view_key', 40)->unique();
            $table->string('person_name', 100);
            $table->string('person_mobile', 20);
            $table->string('state', 12)->default('asked');
            $table->timestamp('wanted_at');
            $table->timestamp('offered_at')->nullable();
            $table->timestamp('meets_at')->nullable();
            // What the buyer wrote, and the seller's last words.
            $table->string('note', 500)->nullable();
            $table->string('answer', 300)->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('over_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'state', 'created_at']);
            $table->index(['state', 'meets_at']);
            $table->index('user_id');
            $table->index(['person_mobile', 'state']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE listing_viewings ADD CONSTRAINT listing_viewings_state_check CHECK (state IN ('asked', 'offered', 'agreed', 'refused', 'withdrawn', 'called_off', 'no_answer', 'done', 'missed'))");
            DB::statement("ALTER TABLE listing_viewings ADD CONSTRAINT listing_viewings_times_check CHECK ((state <> 'offered' OR offered_at IS NOT NULL) AND (state NOT IN ('agreed', 'done', 'missed') OR meets_at IS NOT NULL))");
            DB::statement("ALTER TABLE listing_viewings ADD CONSTRAINT listing_viewings_over_check CHECK ((state IN ('asked', 'offered', 'agreed')) = (over_at IS NULL))");
            // One open wish of a person for a thing, also when a page is sent twice at once. A mobile with an erased person is ''.
            DB::statement("CREATE UNIQUE INDEX listing_viewings_open_unique ON listing_viewings (online_listing_id, person_mobile) WHERE over_at IS NULL AND person_mobile <> ''");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_viewings');
    }
};
