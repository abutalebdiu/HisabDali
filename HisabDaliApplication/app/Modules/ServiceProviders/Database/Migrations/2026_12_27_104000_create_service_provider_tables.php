<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M81.02, M81.03, M81.05 Who offers services: one business each, its own prices, where it works and when it is free. Added by hand (batch 22). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->unique()->constrained('businesses')->cascadeOnDelete();
            // SP-00001, and the end of the address of the public page.
            $table->string('number', 20)->unique();
            $table->string('slug', 60)->unique();
            // draft, waiting (for the admin), active, paused (by the admin), refused.
            $table->string('state', 10)->default('draft');
            // The provider's own switch: takes no new bookings.
            $table->boolean('resting')->default(false);
            $table->string('name', 100);
            // The name before, when it was changed after HisabDali let the provider in; the admin sees it until the next decision.
            $table->string('old_name', 100)->nullable();
            $table->timestamp('renamed_at')->nullable();
            // solo: one technician; shop: several people.
            $table->string('kind', 10)->default('solo');
            $table->smallInteger('experience_years')->nullable();
            $table->string('about', 1000)->nullable();
            // Where it starts from, for "the nearest first".
            $table->string('district', 40);
            $table->string('upazila', 80);
            // What it asks for coming and looking, unless a service has its own.
            $table->bigInteger('visit_paisa')->nullable();
            // Jobs it can take in the same two hours.
            $table->smallInteger('at_once')->default(1);
            // {"0": ["09-11", "11-13"], …}: day of the week (0 = Sunday) => slots.
            $table->jsonb('week');
            // Filled by M81.06 (work done) and M81.12 (ratings); nothing is shown until then.
            $table->integer('jobs_done')->default(0);
            $table->decimal('rating_avg', 3, 2)->nullable();
            $table->integer('rating_count')->default(0);
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamps();

            $table->index(['state', 'applied_at']);
        });

        Schema::create('service_provider_areas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_provider_id')->constrained('service_providers')->cascadeOnDelete();
            $table->string('district', 40);
            // Null = the whole district.
            $table->string('upazila', 80)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['district', 'upazila']);
        });

        // A service the provider offers; the visit charge of its own, or null = the provider's.
        Schema::create('service_offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_provider_id')->constrained('service_providers')->cascadeOnDelete();
            $table->foreignUuid('service_item_id')->constrained('service_items')->restrictOnDelete();
            $table->boolean('is_on')->default(true);
            $table->bigInteger('visit_paisa')->nullable();
            $table->string('note', 250)->nullable();
            $table->timestamps();

            $table->unique(['service_provider_id', 'service_item_id']);
            $table->index(['service_item_id', 'is_on']);
        });

        Schema::create('service_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_offer_id')->constrained('service_offers')->cascadeOnDelete();
            $table->foreignUuid('service_option_id')->constrained('service_options')->cascadeOnDelete();
            $table->bigInteger('price_paisa');
            $table->timestamps();

            $table->unique(['service_offer_id', 'service_option_id']);
        });

        // Labour and parts as the provider asks for them; public, and the start of a quote later (M81.07).
        Schema::create('service_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_provider_id')->constrained('service_providers')->cascadeOnDelete();
            $table->foreignUuid('service_category_id')->nullable()->constrained('service_categories')->nullOnDelete();
            $table->string('kind', 10);
            $table->string('name', 100);
            $table->string('unit', 30)->nullable();
            $table->bigInteger('price_paisa');
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->index(['service_provider_id', 'kind', 'position']);
        });

        // Days, or some slots of a day, on which it does not work.
        Schema::create('service_days_off', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_provider_id')->constrained('service_providers')->cascadeOnDelete();
            $table->date('day');
            // Null = the whole day.
            $table->jsonb('slots')->nullable();
            $table->string('note', 150)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['service_provider_id', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_providers ADD CONSTRAINT service_providers_state_check CHECK (state IN ('draft', 'waiting', 'active', 'paused', 'refused') AND kind IN ('solo', 'shop') AND at_once BETWEEN 1 AND 50 AND coalesce(visit_paisa, 0) >= 0)");
            DB::statement("ALTER TABLE service_rates ADD CONSTRAINT service_rates_kind_check CHECK (kind IN ('labour', 'part') AND price_paisa > 0)");
            DB::statement('ALTER TABLE service_prices ADD CONSTRAINT service_prices_price_check CHECK (price_paisa > 0)');
            DB::statement('ALTER TABLE service_offers ADD CONSTRAINT service_offers_visit_check CHECK (coalesce(visit_paisa, 0) >= 0)');
            DB::statement("CREATE UNIQUE INDEX service_provider_areas_once ON service_provider_areas (service_provider_id, district, coalesce(upazila, ''))");
        }
    }

    public function down(): void
    {
        foreach (['service_days_off', 'service_rates', 'service_prices', 'service_offers', 'service_provider_areas', 'service_providers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
