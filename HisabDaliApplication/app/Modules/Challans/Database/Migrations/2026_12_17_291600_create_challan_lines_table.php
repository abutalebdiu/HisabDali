<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M12.09 Lines of a delivery challan, without prices. Added by hand.
 * source_line_id is the sale's voucher line or the order's quotation line;
 * qty is in the same unit as that line. Delivered so far on a source line
 * = Σ qty of its lines on challans that are not cancelled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('challan_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('challan_id')->constrained('challans')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->uuid('source_line_id');
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignUuid('unit_id')->constrained('units')->restrictOnDelete();
            $table->string('description', 200);
            $table->decimal('qty', 14, 3);
            $table->timestamps();

            $table->unique(['challan_id', 'line_no']);
            $table->index(['business_id', 'source_line_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE challan_lines ADD CONSTRAINT challan_lines_qty_check CHECK (qty > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('challan_lines');
    }
};
