<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The business's products (items, M04.02), with the light stock fields of
 * M09.01 (SRS R1 Part 2a M04.02, Part 3a M09.01). The categories table is
 * made earlier by the Categories module's shared migration
 * (database/migrations/2026_12_13_165000_create_product_categories_table.php).
 * Primary keys are UUIDs (SRS Part 1 D-4).
 *
 * The basic product stays light (Plan decision of 13 Dec, M15.11): name,
 * kind, category, unit, pack size, code, buying and selling price, stock.
 * Photos, long description and variants live in the online listing (M15.11).
 *
 * Build note BN-11: until stores, vouchers and stock movements exist
 * (M09.01 stores, M09.02, M13.07), the opening stock is kept on the item
 * row (opening_qty in the base unit, opening_rate per base unit,
 * opening_date). When stock movements arrive it becomes one opening
 * movement in the main store "বাড়ি".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The business this record belongs to (SRS M02.04).
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // goods = bought to sell, input = used in the business's own work, service = no stock.
            $table->string('item_type', 10)->default('goods');
            $table->string('name', 120);
            $table->string('name_en', 120)->nullable();
            $table->foreignUuid('category_id')->constrained('product_categories');
            // Barcode or the shop's own code; unique among the business's active items (checked in the form).
            $table->string('code', 40)->nullable();
            // Stock is kept and priced in the base unit; it cannot change once stock exists (BR-M04.02-02).
            $table->foreignUuid('base_unit_id')->constrained('units');
            // One larger unit for this item, such as 1 বস্তা = 50 kg (item-scope conversion, M04.03).
            $table->foreignUuid('pack_unit_id')->nullable()->constrained('units');
            $table->decimal('pack_factor', 18, 6)->nullable();
            // Prices per base unit. The selling price is the starting price on a sale; it can be changed there.
            $table->decimal('buy_price', 14, 2)->nullable();
            $table->decimal('sell_price', 14, 2)->nullable();
            $table->boolean('track_stock')->default(true);
            $table->decimal('low_stock_qty', 14, 3)->nullable();
            $table->boolean('is_restricted')->default(false);
            $table->string('registration_no', 60)->nullable();
            // brand, pack_size (M04.02 "attributes"; named details so it never clashes with Eloquent's own $attributes).
            $table->json('details')->nullable();
            // BN-11: opening stock until stock movements exist.
            $table->decimal('opening_qty', 14, 3)->default(0);
            $table->decimal('opening_rate', 14, 4)->nullable();
            $table->date('opening_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('archived_at')->nullable();
            $table->index(['business_id', 'status', 'name']);
            $table->index(['business_id', 'code']);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE items ADD CONSTRAINT items_type_check CHECK (item_type IN ('goods', 'input', 'service'))");
            DB::statement("ALTER TABLE items ADD CONSTRAINT items_status_check CHECK (status IN ('active', 'archived'))");
            // FR-M04.02-05: a service never keeps stock.
            DB::statement("ALTER TABLE items ADD CONSTRAINT items_service_no_stock CHECK (NOT (item_type = 'service' AND track_stock))");
            DB::statement('ALTER TABLE items ADD CONSTRAINT items_pack_pair CHECK ((pack_unit_id IS NULL) = (pack_factor IS NULL))');
            DB::statement('ALTER TABLE items ADD CONSTRAINT items_opening_not_negative CHECK (opening_qty >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
