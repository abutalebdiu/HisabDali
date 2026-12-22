<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M19.04 Where a courier goes and what it calls the place, a seller's own
 * account with a courier (keys encrypted), and the parcels with their way.
 * One order has one live parcel at a time; one called off stays as history.
 * Added by hand (batch 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courier_areas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('courier_id')->constrained('couriers')->cascadeOnDelete();
            $table->string('district', 30);
            // '' = the whole district.
            $table->string('upazila', 100)->default('');
            $table->boolean('served')->default(true);
            // The courier's own numbers of the city, zone and area.
            $table->string('their_city', 40)->nullable();
            $table->string('their_zone', 40)->nullable();
            $table->string('their_area', 40)->nullable();
            $table->timestamps();

            $table->unique(['courier_id', 'district', 'upazila']);
        });

        Schema::create('seller_couriers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('courier_id')->constrained('couriers')->cascadeOnDelete();
            $table->text('credentials')->nullable();
            $table->boolean('enabled')->default(false);
            $table->boolean('sandbox')->default(false);
            $table->boolean('auto_finish')->default(false);
            $table->string('notice_key', 48)->unique();
            $table->timestamp('checked_at')->nullable();
            $table->boolean('check_ok')->nullable();
            $table->string('check_note', 200)->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'courier_id']);
        });

        Schema::create('parcels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->constrained('seller_orders')->cascadeOnDelete();
            $table->foreignUuid('courier_id')->constrained('couriers')->restrictOnDelete();
            // What the courier is told as the seller's own number; another one for each try.
            $table->string('invoice', 40)->unique();
            $table->string('via', 10);
            $table->string('state', 20);
            $table->string('consignment_no', 60)->nullable();
            $table->string('tracking_no', 60)->nullable();
            $table->bigInteger('cod_paisa')->default(0);
            $table->integer('grams')->nullable();
            $table->bigInteger('charge_paisa')->nullable();
            $table->string('their_state', 80)->nullable();
            $table->string('note', 300)->nullable();
            $table->timestamp('given_at')->nullable();
            $table->timestamp('moved_at')->nullable();
            $table->timestamp('looked_at')->nullable();
            $table->timestamp('late_told_at')->nullable();
            $table->timestamp('over_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'state', 'created_at']);
            $table->index(['courier_id', 'state']);
            $table->index('consignment_no');
        });

        Schema::create('parcel_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->string('state', 20);
            $table->string('side', 10);
            $table->string('their_state', 80)->nullable();
            $table->string('words', 300)->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('happened_at');
            $table->timestamp('created_at');

            $table->index(['parcel_id', 'happened_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE parcels ADD CONSTRAINT parcels_state_check CHECK (state IN ('asked', 'booked', 'with_courier', 'moving', 'out', 'held', 'delivered', 'partly', 'returning', 'returned', 'lost', 'cancelled'))");
            DB::statement("ALTER TABLE parcels ADD CONSTRAINT parcels_via_check CHECK (via IN ('hand', 'server'))");
            DB::statement('ALTER TABLE parcels ADD CONSTRAINT parcels_money_check CHECK (cod_paisa >= 0 AND coalesce(charge_paisa, 0) >= 0 AND coalesce(grams, 1) > 0)');
            DB::statement("CREATE UNIQUE INDEX parcels_one_live ON parcels (seller_order_id) WHERE state <> 'cancelled'");
            DB::statement("ALTER TABLE parcel_steps ADD CONSTRAINT parcel_steps_side_check CHECK (side IN ('seller', 'courier', 'system'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('parcel_steps');
        Schema::dropIfExists('parcels');
        Schema::dropIfExists('seller_couriers');
        Schema::dropIfExists('courier_areas');
    }
};
