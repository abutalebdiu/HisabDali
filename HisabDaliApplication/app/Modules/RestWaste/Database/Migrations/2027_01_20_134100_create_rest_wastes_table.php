<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M82.04 Food that was not sold: a dish that was left over, spoilt or sent
 * back, raw material that went bad, and the food of the staff. What left the
 * stock for it is on vouchers dish_use (cooked) or a stock paper "damage"
 * (raw); a dish without a recipe has neither and is only counted. Whether a
 * row stands is read from its paper. Added by hand (batch 46).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rest_wastes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('kind', 10); // cooked | raw
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            // The name as it was on that day.
            $table->string('name', 200);
            // Plates or pieces of a dish; raw material in its smallest unit.
            $table->decimal('qty', 14, 3);
            $table->string('reason', 20);
            $table->string('reason_words', 60)->nullable();
            // Of raw material. What a dish took out of the stock is a rest_uses row with the id of this one as its form_key (DishUses\Support\Wasted).
            $table->foreignUuid('stock_entry_id')->nullable()->unique()->constrained('stock_entries')->cascadeOnDelete();
            // The order it was called off from, when it was cooked already (RestOrders); no key, its module may go its own way.
            $table->uuid('order_id')->nullable()->index();
            $table->uuid('form_key');
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->timestampTz('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key', 'line_no']);
            $table->index(['business_id', 'day']);
            $table->index(['business_id', 'item_id', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE rest_wastes ADD CONSTRAINT rest_wastes_check CHECK (qty > 0 AND kind IN ('cooked', 'raw') AND (kind = 'cooked' OR stock_entry_id IS NOT NULL) AND (kind = 'raw' OR stock_entry_id IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_wastes');
    }
};
