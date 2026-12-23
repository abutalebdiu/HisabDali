<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M81.01 to M81.03 What can be booked: kinds of service, services, their options; and the places where it is not open. Added by hand (batch 22). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The key of the one category list of shop, ads and services (App\Support\Site\MarketCategories).
            $table->string('slug', 40)->unique();
            $table->string('icon', 8)->nullable();
            $table->string('name_bn', 80);
            $table->string('name_en', 80);
            // Null = the general setting.
            $table->smallInteger('warranty_days')->nullable();
            // Limits of what a provider may ask (M81.02); they count only while the admin has them switched on.
            $table->bigInteger('min_paisa')->nullable();
            $table->bigInteger('max_paisa')->nullable();
            $table->bigInteger('visit_max_paisa')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('position')->default(0);
            $table->timestamps();
        });

        Schema::create('service_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_category_id')->constrained('service_categories')->restrictOnDelete();
            $table->string('slug', 60)->unique();
            $table->string('icon', 8)->nullable();
            $table->string('name_bn', 100);
            $table->string('name_en', 100);
            // fixed: a price for each option; visit_quote: a visit charge, then a quote; hourly: a price for an hour.
            $table->string('price_type', 12)->default('fixed');
            // About how long the work takes.
            $table->smallInteger('minutes')->default(60);
            $table->smallInteger('warranty_days')->nullable();
            // One line each.
            $table->text('includes_bn')->nullable();
            $table->text('includes_en')->nullable();
            $table->text('excludes_bn')->nullable();
            $table->text('excludes_en')->nullable();
            $table->text('about_bn')->nullable();
            $table->text('about_en')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->index(['service_category_id', 'position']);
        });

        Schema::create('service_options', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_item_id')->constrained('service_items')->cascadeOnDelete();
            $table->string('name_bn', 80);
            $table->string('name_en', 80);
            // Of this option; null = those of the category.
            $table->bigInteger('min_paisa')->nullable();
            $table->bigInteger('max_paisa')->nullable();
            // Shown to the provider as a hint.
            $table->bigInteger('suggest_paisa')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->index(['service_item_id', 'position']);
        });

        // The whole country is open (owner, 13 December 2026); a row here shuts a district or an upazila, for all services or one kind.
        Schema::create('service_closed_areas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('district', 40);
            $table->string('upazila', 80)->nullable();
            $table->foreignUuid('service_category_id')->nullable()->constrained('service_categories')->cascadeOnDelete();
            $table->string('reason', 250)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['district', 'upazila']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_items ADD CONSTRAINT service_items_price_type_check CHECK (price_type IN ('fixed', 'visit_quote', 'hourly') AND minutes > 0)");
            DB::statement("CREATE UNIQUE INDEX service_closed_areas_once ON service_closed_areas (district, coalesce(upazila, ''), coalesce(service_category_id::text, ''))");
            DB::statement('ALTER TABLE service_categories ADD CONSTRAINT service_categories_limits_check CHECK (coalesce(min_paisa, 0) >= 0 AND coalesce(max_paisa, 1) > 0 AND (min_paisa IS NULL OR max_paisa IS NULL OR min_paisa <= max_paisa) AND coalesce(visit_max_paisa, 0) >= 0)');
            DB::statement('ALTER TABLE service_options ADD CONSTRAINT service_options_limits_check CHECK (coalesce(min_paisa, 0) >= 0 AND coalesce(max_paisa, 1) > 0 AND (min_paisa IS NULL OR max_paisa IS NULL OR min_paisa <= max_paisa) AND coalesce(suggest_paisa, 1) > 0)');
        }
    }

    public function down(): void
    {
        foreach (['service_closed_areas', 'service_options', 'service_items', 'service_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
