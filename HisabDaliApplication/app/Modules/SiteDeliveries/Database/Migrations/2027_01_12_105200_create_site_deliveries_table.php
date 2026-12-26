<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M64.03 A vehicle with goods to a site (batch 38): one row beside one challan.
 * Goods stand on the challan, money on the vouchers; hire and charge here are
 * what was typed, the books are what counts. Added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('challan_id')->unique()->constrained('challans')->cascadeOnDelete();
            $table->foreignUuid('customer_site_id')->constrained('customer_sites')->cascadeOnDelete();
            $table->foreignUuid('sale_voucher_id')->constrained('vouchers')->cascadeOnDelete();
            // Goods that never saw the shop: bought and sold in the same go.
            $table->foreignUuid('purchase_voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->date('day');
            $table->string('source', 10)->default('store');
            $table->string('vehicle', 10)->nullable();
            $table->string('vehicle_number', 40)->nullable();
            // A name in words or a party; never a mobile.
            $table->string('driver_name', 80)->nullable();
            $table->foreignUuid('driver_party_id')->nullable()->constrained('parties')->nullOnDelete();
            // Who bears the hire: shop, bill (the customer, on a bill of the shop) or customer (he pays the driver himself).
            $table->string('hire_by', 10)->nullable();
            $table->bigInteger('hire_paisa')->default(0);
            $table->bigInteger('charge_paisa')->default(0);
            // The expense of the shop, and the bill to the customer.
            $table->foreignUuid('hire_voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('hire_sale_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->string('state', 10)->default('planned');
            $table->timestamp('left_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->string('cancelled_word', 200)->nullable();
            $table->string('note', 200)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'day']);
            $table->index('customer_site_id');
            $table->index('sale_voucher_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE site_deliveries ADD CONSTRAINT site_deliveries_state_check CHECK (state IN ('planned', 'on_way', 'arrived', 'cancelled'))");
            DB::statement("ALTER TABLE site_deliveries ADD CONSTRAINT site_deliveries_words_check CHECK (source IN ('store', 'straight') AND (vehicle IS NULL OR vehicle IN ('truck', 'pickup', 'van', 'trolley', 'other')) AND (hire_by IS NULL OR hire_by IN ('shop', 'bill', 'customer')))");
            DB::statement('ALTER TABLE site_deliveries ADD CONSTRAINT site_deliveries_sums_check CHECK (hire_paisa >= 0 AND charge_paisa >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_deliveries');
    }
};
