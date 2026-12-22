<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M16.04 Products a person with an account saved for later, with the price
 * they had then. A visitor's list is in the session (Wishlist). told_paisa
 * and told_at: the last price the person was told of, and when; was_out: it
 * was sold out since, so its return is news. wishlist_stops: who wants no
 * news of it. Added by hand (batch 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishlist_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            // A product's address never changes; the link empties when its seller deletes it. A sample product has none.
            $table->string('slug', 100);
            $table->foreignUuid('online_listing_id')->nullable()->constrained('online_listings')->nullOnDelete();
            // Its name then, to show when it is not sold any more.
            $table->string('name', 160);
            $table->bigInteger('price_paisa')->nullable();
            $table->bigInteger('told_paisa')->nullable();
            $table->timestamp('told_at')->nullable();
            $table->boolean('was_out')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'slug']);
            $table->index('online_listing_id');
        });

        Schema::create('wishlist_stops', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wishlist_stops');
        Schema::dropIfExists('wishlist_items');
    }
};
