<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M67.02 One good made on a day: one row and one voucher (bake_run), whose
 * lines say what went into it and what it is worth. Added by hand (batch 40).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bake_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignUuid('recipe_id')->nullable()->constrained('bake_recipes')->nullOnDelete();
            $table->date('day');
            // In the base unit of the item.
            $table->decimal('qty', 14, 3);
            // Who made it: staff of HR (M79), never without it.
            $table->foreignUuid('maker_party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->string('state', 10)->default('done');
            $table->string('note', 200)->nullable();
            $table->uuid('form_key');
            $table->string('undo_reason', 300)->nullable();
            $table->timestampTz('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key', 'item_id']);
            $table->index(['business_id', 'day']);
            $table->index(['maker_party_id', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bake_batches ADD CONSTRAINT bake_batches_state_check CHECK (state IN ('done', 'undone'))");
            DB::statement('ALTER TABLE bake_batches ADD CONSTRAINT bake_batches_qty_check CHECK (qty > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bake_batches');
    }
};
