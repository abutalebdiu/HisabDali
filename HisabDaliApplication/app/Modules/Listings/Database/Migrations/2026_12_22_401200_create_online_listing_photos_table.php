<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M15.11 Photos of a listing, up to listings.max_photos, drawn again small
 * (ListingPhotos). They are not part of the phone's offline data. Added by
 * hand (batch 12).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_listing_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('online_listing_id')->constrained('online_listings')->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('thumb_path', 255);
            $table->unsignedInteger('bytes')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->smallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['online_listing_id', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_listing_photos');
    }
};
