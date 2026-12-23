<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M46.04 Paper and ink of a printing press. They are ordinary items of M09;
 * press_goods says which items (ink, plates, chemicals) the press keeps on
 * its own page, papers are known by press_papers.item_id. press_uses and
 * press_use_lines say what was used on a job, and how much of it was
 * spoilt. What is there is always read from the stock. Added by hand (batch 29).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('press_goods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            // ink, plate, chemical, other.
            $table->string('kind', 10);
            $table->timestamps();
            $table->unique(['business_id', 'item_id']);
        });

        Schema::create('press_uses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('no');
            $table->foreignUuid('job_id')->constrained('press_jobs')->cascadeOnDelete();
            $table->foreignUuid('store_id')->nullable()->constrained('stock_locations')->restrictOnDelete();
            $table->date('day');
            // Paper the customer brought: words only, never stock.
            $table->string('own_words', 200)->nullable();
            $table->string('note', 200)->nullable();
            // The voucher press_use; none when only paper of the customer was written down.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->string('state', 10)->default('done');
            $table->string('undo_reason', 250)->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'no']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['job_id', 'state']);
            $table->index(['business_id', 'day']);
        });

        Schema::create('press_use_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('use_id')->constrained('press_uses')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            // In the base unit of the item; the spoilt ones are in "qty_base" too.
            $table->decimal('qty_base', 14, 3);
            $table->decimal('spoilt_base', 14, 3)->default(0);
            $table->string('spoilt_words', 120)->nullable();
            $table->bigInteger('cost_paisa')->default(0);
            $table->unsignedSmallInteger('line_no');
            $table->timestamps();
            $table->index(['use_id', 'line_no']);
            $table->index(['business_id', 'item_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE press_goods ADD CONSTRAINT press_goods_kind CHECK (kind IN ('ink', 'plate', 'chemical', 'other'))");
            DB::statement("ALTER TABLE press_uses ADD CONSTRAINT press_uses_state CHECK (state IN ('done', 'undone'))");
            DB::statement('ALTER TABLE press_use_lines ADD CONSTRAINT press_use_lines_spoilt CHECK (spoilt_base >= 0 AND spoilt_base <= qty_base)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('press_use_lines');
        Schema::dropIfExists('press_uses');
        Schema::dropIfExists('press_goods');
    }
};
