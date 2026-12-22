<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M15.03 The seller's public store page: one per business. Added by hand
 * (a settings page of the business, not a list). Images sit on the private
 * disk and are served by the store route only while the page is public.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_stores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->unique()->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('slug', 60)->unique();
            $table->string('about', 1000)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('cover_path', 255)->nullable();
            $table->boolean('show_phone')->default(false);
            $table->string('phone', 20)->nullable();
            $table->string('district', 40)->nullable();
            $table->string('upazila', 80)->nullable();
            $table->string('address_line', 200)->nullable();
            $table->jsonb('open_days')->nullable();
            $table->string('opens_at', 5)->nullable();
            $table->string('closes_at', 5)->nullable();
            $table->boolean('has_pickup')->default(true);
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE seller_stores ADD CONSTRAINT seller_stores_slug_check CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_stores');
    }
};
