<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M30.02, M58.05 "Her milk was kept apart": the milk of one animal at one
 * time of a day that was not sold, because the days after a medicine were not
 * over. The litres are not here, they stand in livestock_records. Written
 * only by App\Modules\LivestockBooks\Support\KeptMilk. Added by hand (batch 36).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('livestock_milk_kept', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_unit_id')->constrained('livestock_units')->cascadeOnDelete();
            $table->date('day');
            $table->string('time', 7);
            // Said on a sale of all milk: it goes when the sale is taken back. Empty: said on the round.
            $table->foreignUuid('livestock_trade_id')->nullable()->constrained('livestock_trades')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['livestock_unit_id', 'day', 'time']);
            $table->index(['business_id', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE livestock_milk_kept ADD CONSTRAINT livestock_milk_kept_check CHECK (time IN ('morning', 'evening'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('livestock_milk_kept');
    }
};
