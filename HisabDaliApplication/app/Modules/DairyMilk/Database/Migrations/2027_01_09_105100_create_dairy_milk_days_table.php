<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M58.02 Where the milk of a day went that nobody sold: the calves drank it,
 * it was kept at home, it was spoiled. The milk itself is in livestock_records
 * (one row for a cow and a time of day), what was sold in livestock_trades.
 * Written only by DairyMilk\Support\MilkDays. Added by hand (batch 35).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dairy_milk_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->decimal('calf', 9, 2)->default(0);
            $table->decimal('home', 9, 2)->default(0);
            $table->decimal('spoiled', 9, 2)->default(0);
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dairy_milk_days');
    }
};
