<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M85.06 What a farmer counts in the cost of one cycle beside its own papers:
 * the lease of the pond for its days, what was said to be for it, the cost of
 * before he began here, and the worth of fry out of his own hatchery. Only
 * ticks, no sums. A cycle without a row has the usual ones (FishProfit\
 * Support\Counted). Added by hand (batch 48).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fish_profit_choices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_batch_id')->unique()->constrained('livestock_batches')->cascadeOnDelete();
            $table->boolean('lease');
            $table->boolean('linked');
            $table->boolean('before');
            $table->boolean('own');
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('business_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fish_profit_choices');
    }
};
