<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M63.01 Goods by IMEI or serial, written by hand (batch 38): serial_units is
 * one piece, serial_numbers its one or two numbers (each is there once in a
 * business while its piece is in stock), serial_moves what happened to it.
 * The state after taking a voucher back is read from the moves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serial_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('number', 40);
            $table->string('number2', 40)->nullable();
            $table->string('kind', 10);
            $table->string('state', 20)->default('in_stock');
            $table->foreignUuid('purchase_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('sale_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('sale_line_id')->nullable()->constrained('voucher_lines')->nullOnDelete();
            $table->string('note', 250)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'item_id', 'state']);
            $table->index('purchase_voucher_id');
            $table->index('sale_voucher_id');
        });

        Schema::create('serial_numbers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('serial_unit_id')->constrained('serial_units')->cascadeOnDelete();
            $table->unsignedTinyInteger('slot')->default(1);
            $table->string('number', 40);
            // True while the piece stands in the stock.
            $table->boolean('live')->default(true);
            $table->unique(['serial_unit_id', 'slot']);
            $table->index(['business_id', 'number']);
        });

        Schema::create('serial_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('serial_unit_id')->constrained('serial_units')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('state', 20);
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('voucher_line_id')->nullable()->constrained('voucher_lines')->nullOnDelete();
            $table->foreignUuid('stock_entry_id')->nullable()->constrained('stock_entries')->nullOnDelete();
            $table->string('number', 90)->nullable();
            $table->string('note', 250)->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['serial_unit_id', 'id']);
            $table->index('voucher_id');
            $table->index('stock_entry_id'); // asked whenever a paper of the stock is taken back, in every shop
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE serial_units ADD CONSTRAINT serial_units_state_check CHECK (state IN ('in_stock', 'sold', 'with_supplier', 'gone', 'dropped'))");
        }
        DB::statement('CREATE UNIQUE INDEX serial_numbers_live_unique ON serial_numbers (business_id, number) WHERE live');
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_moves');
        Schema::dropIfExists('serial_numbers');
        Schema::dropIfExists('serial_units');
    }
};
