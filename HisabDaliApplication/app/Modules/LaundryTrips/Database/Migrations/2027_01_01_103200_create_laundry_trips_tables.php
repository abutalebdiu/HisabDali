<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M43.04 Fetching clothes from a customer's home and bringing them back
 * (batch 27). A trip has a day, a person who goes and what the customer pays
 * for it (it goes to the order as carry_paisa). Money the person took at the
 * door is only noted here; it gets into the books when the counter takes it
 * (laundry_trip_receipts), as a bill or a collection of LaundryBills.
 * Written only by App\Modules\LaundryTrips\Support\Trips and TripMoney.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laundry_trips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Own running number of the business: LV-12.
            $table->unsignedInteger('no');
            $table->string('kind', 5); // fetch, bring
            $table->string('state', 10)->default('asked'); // asked, on_way, done, not_home, cancelled
            // A bring trip has one from the start; a fetch trip gets it when the clothes are written down.
            $table->foreignUuid('order_id')->nullable()->constrained('laundry_orders')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties');
            $table->string('customer_name', 100)->nullable();
            // Address, mobile and note go some months after the day (setting trip_keep_months).
            $table->string('mobile', 20)->nullable();
            $table->string('address', 250)->nullable();
            $table->string('note', 250)->nullable();
            $table->timestampTz('cleared_at')->nullable();
            $table->foreignUuid('area_id')->nullable()->constrained('laundry_areas');
            // What this trip adds to the bill of the order.
            $table->bigInteger('fee_paisa')->default(0);
            // Typed by a person: the free sum of the area has no say then.
            $table->boolean('fee_typed')->default(false);
            $table->date('day');
            $table->string('from_time', 5)->nullable();
            $table->string('to_time', 5)->nullable();
            // Who goes: a party with the role worker, or a member of the business; the name as it was then.
            $table->foreignUuid('worker_id')->nullable()->constrained('parties');
            $table->foreignUuid('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('worker_name', 100)->nullable();
            // Place in the row of stops of that person and day.
            $table->unsignedSmallInteger('sort')->default(0);
            // How often nobody was at home.
            $table->unsignedSmallInteger('misses')->default(0);
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->foreignUuid('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('person', 100)->nullable();
            // Taken at the door, and how much of it the counter has got. open_money: these two are not settled yet.
            $table->bigInteger('taken_paisa')->default(0);
            $table->bigInteger('received_paisa')->default(0);
            $table->boolean('open_money')->default(false);
            $table->string('settle_note', 200)->nullable();
            $table->timestampTz('settled_at')->nullable();
            $table->foreignUuid('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 200)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'no']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day', 'state']);
            $table->index(['order_id']);
            $table->index(['business_id', 'open_money']);
        });

        Schema::create('laundry_trip_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('trip_id')->constrained('laundry_trips')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->bigInteger('amount_paisa');
            // The sale of the bill, or the collection, that has the money in the books.
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers');
            $table->uuid('form_key');
            $table->timestampTz('received_at');
            $table->foreignUuid('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['trip_id', 'form_key']);
            $table->index('voucher_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE laundry_trips ADD CONSTRAINT laundry_trips_check CHECK (kind IN ('fetch', 'bring') AND state IN ('asked', 'on_way', 'done', 'not_home', 'cancelled') AND (kind = 'fetch' OR order_id IS NOT NULL) AND fee_paisa >= 0 AND taken_paisa >= 0 AND received_paisa >= 0 AND (worker_id IS NULL OR membership_id IS NULL))");
            // The clothes of an order are out with one person at a time.
            DB::statement("CREATE UNIQUE INDEX laundry_trips_one_bring ON laundry_trips (order_id) WHERE kind = 'bring' AND state IN ('asked', 'on_way', 'not_home')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laundry_trip_receipts');
        Schema::dropIfExists('laundry_trips');
    }
};
