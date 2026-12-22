<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M17.08 Another weight, quantity or price than was ordered, found while the
 * goods are packed: what the seller wrote, and the buyer's answer when it
 * needs one. One waits at a time. Added by hand (batch 14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->constrained('seller_orders')->cascadeOnDelete();
            // asked = waits for the buyer; done = needed no yes, or got it.
            $table->string('state', 10);
            $table->string('reason', 10);
            $table->string('note', 300)->nullable();
            // order line id => {qty (thousandths), rate_paisa}, only the lines that change.
            $table->jsonb('lines');
            $table->bigInteger('old_total_paisa');
            $table->bigInteger('new_total_paisa');
            $table->boolean('needs_yes');
            $table->timestamp('asked_at');
            $table->timestamp('answer_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['seller_order_id', 'asked_at']);
            $table->index(['state', 'answer_by']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE order_changes ADD CONSTRAINT order_changes_state_check CHECK (state IN ('asked', 'done', 'refused', 'lapsed', 'withdrawn'))");
            DB::statement("ALTER TABLE order_changes ADD CONSTRAINT order_changes_reason_check CHECK (reason IN ('weight', 'quality', 'short', 'other'))");
            DB::statement("CREATE UNIQUE INDEX order_changes_one_asked ON order_changes (seller_order_id) WHERE state = 'asked'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_changes');
    }
};
