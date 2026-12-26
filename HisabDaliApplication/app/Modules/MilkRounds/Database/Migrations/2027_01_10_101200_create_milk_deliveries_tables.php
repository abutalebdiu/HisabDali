<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M58.05 The milk given to each daily customer in the morning and in the
 * evening. 0 is written too ("took none that day"). The price is looked up by
 * the day (milk_prices) until the milk is on a bill; then the price of the
 * bill stands here. Written only by App\Modules\MilkRounds\Support\Deliveries,
 * the two columns of the bill by App\Modules\MilkBills\Support\MilkBills.
 * Added by hand (batch 36).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('milk_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('milk_customer_id')->constrained('milk_customers')->cascadeOnDelete();
            $table->date('day');
            // morning or evening.
            $table->string('time', 7);
            $table->decimal('qty', 8, 2);
            // A price typed for this milk alone (a collector pays by fat), and why, in words.
            $table->bigInteger('price_paisa')->nullable();
            $table->string('price_note', 60)->nullable();
            // On a bill: which, and the price of a litre that is on it.
            $table->foreignUuid('milk_bill_id')->nullable()->constrained('milk_bills')->nullOnDelete();
            $table->bigInteger('billed_price_paisa')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['milk_customer_id', 'day', 'time']);
            $table->index(['business_id', 'day']);
            $table->index('milk_bill_id');
        });

        // One round: what was said about the milk of cows in their days after a medicine.
        Schema::create('milk_round_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('time', 7);
            // kept (apart, not sold) or mixed (sold all the same, with a reason); empty: nobody had to be asked.
            $table->string('wait', 5)->nullable();
            $table->string('wait_reason', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'day', 'time']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE milk_deliveries ADD CONSTRAINT milk_deliveries_check CHECK (time IN ('morning', 'evening') AND qty >= 0 AND (price_paisa IS NULL OR price_paisa > 0) AND (milk_bill_id IS NULL OR billed_price_paisa > 0))");
            DB::statement("ALTER TABLE milk_round_days ADD CONSTRAINT milk_round_days_check CHECK (time IN ('morning', 'evening') AND (wait IS NULL OR wait IN ('kept', 'mixed')))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('milk_round_days');
        Schema::dropIfExists('milk_deliveries');
    }
};
