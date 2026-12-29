<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M67.04 Shops and own outlets a bakery supplies (batch 40). A shop is an
 * ordinary customer who takes on credit; an own outlet is a store of the
 * business. Started from "php artisan hisab:crud bake_outlets", then
 * hand-edited; the goods with their own price were added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bake_outlets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->default('shop');
            $table->foreignUuid('party_id')->nullable()->unique()->constrained('parties')->cascadeOnDelete();
            $table->foreignUuid('stock_location_id')->nullable()->unique()->constrained('stock_locations')->cascadeOnDelete();
            // Place on the morning round.
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('state', 10)->default('open');
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'state', 'sort']);
        });

        // What an outlet takes and for how much, from a day on; the last row by a day counts. No price: the common one.
        Schema::create('bake_outlet_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bake_outlet_id')->constrained('bake_outlets')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->date('from_on');
            $table->boolean('usual')->default(true);
            $table->unsignedBigInteger('price_paisa')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['bake_outlet_id', 'item_id', 'from_on']);
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bake_outlets ADD CONSTRAINT bake_outlets_kind_check CHECK ((kind = 'shop' AND party_id IS NOT NULL AND stock_location_id IS NULL) OR (kind = 'own' AND stock_location_id IS NOT NULL AND party_id IS NULL))");
            DB::statement("ALTER TABLE bake_outlets ADD CONSTRAINT bake_outlets_state_check CHECK (state IN ('open', 'closed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bake_outlet_prices');
        Schema::dropIfExists('bake_outlets');
    }
};
