<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M85.05 The hatchery. Brood fish are groups of their own (males and females
 * apart) and not a culture cycle: a cycle counts one number, ends with a
 * harvest and would stand among the ponds to be fed and sold. What is left of
 * a group and of a lot is always the sum of its moves. Added by hand (batch 47).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hatch_broods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('species', 80);
            // The pond or tank they stand in (form pond of Livestock), or a place in words.
            $table->foreignUuid('livestock_unit_id')->nullable()->constrained('livestock_units')->nullOnDelete();
            $table->string('place', 80)->nullable();
            $table->string('origin', 10);
            $table->string('origin_note', 120)->nullable();
            $table->date('since');
            $table->decimal('avg_kg', 8, 3)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('state', 10)->default('here');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state']);
        });

        Schema::create('hatch_brood_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('hatch_brood_id')->constrained('hatch_broods')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->date('day');
            // More or fewer: signed.
            $table->integer('females')->default(0);
            $table->integer('males')->default(0);
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->uuid('form_key');
            $table->timestampTz('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['hatch_brood_id', 'day']);
        });

        // One round of breeding; the money of it stands on its operation (hatch_run).
        Schema::create('hatch_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->restrictOnDelete();
            $table->string('species', 80);
            $table->date('day');
            $table->foreignUuid('hatch_brood_id')->nullable()->constrained('hatch_broods')->nullOnDelete();
            $table->unsignedInteger('females')->nullable();
            $table->unsignedInteger('males')->nullable();
            $table->decimal('brood_kg', 10, 3)->nullable();
            // The injection: what, when and by whom, in his own words.
            $table->string('injection', 200)->nullable();
            $table->string('by_whom', 100)->nullable();
            $table->foreignUuid('livestock_unit_id')->nullable()->constrained('livestock_units')->nullOnDelete();
            $table->string('place', 80)->nullable();
            $table->decimal('hours', 6, 1)->nullable();
            $table->unsignedBigInteger('eggs_gram')->nullable();
            $table->string('state', 10)->default('running');
            $table->date('finished_on')->nullable();
            $table->string('finish_note', 200)->nullable();
            $table->string('note', 300)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
        });

        // What was used: for a round, or for the brood fish of a group. Law: which substances, and from where.
        Schema::create('hatch_costs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('hatch_run_id')->nullable()->constrained('hatch_runs')->cascadeOnDelete();
            $table->foreignUuid('hatch_brood_id')->nullable()->constrained('hatch_broods')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('source', 8);
            $table->string('name', 120);
            $table->date('day');
            $table->foreignUuid('item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->decimal('qty', 14, 3)->nullable();
            $table->string('unit', 20)->nullable();
            $table->unsignedBigInteger('cost_paisa')->nullable();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('from_whom', 120)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->uuid('form_key');
            $table->timestampTz('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['hatch_run_id', 'day']);
            $table->index(['hatch_brood_id', 'day']);
        });

        // Spawn (grams) or fry (pieces) of one round.
        Schema::create('hatch_lots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('hatch_run_id')->constrained('hatch_runs')->cascadeOnDelete();
            $table->uuid('from_lot_id')->nullable();
            $table->string('stage', 8);
            $table->string('unit', 8);
            $table->string('species', 80);
            $table->string('size', 60)->nullable();
            $table->unsignedInteger('per_kg')->nullable();
            // The day the spawn came out, or was put into the nursery.
            $table->date('day');
            $table->foreignUuid('livestock_unit_id')->nullable()->constrained('livestock_units')->nullOnDelete();
            $table->string('place', 80)->nullable();
            $table->string('note', 200)->nullable();
            $table->uuid('form_key');
            $table->timestampTz('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'stage', 'day']);
            $table->index('hatch_run_id');
        });

        Schema::table('hatch_lots', fn (Blueprint $table) => $table->foreign('from_lot_id')->references('id')->on('hatch_lots')->nullOnDelete());

        Schema::create('hatch_sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->unsignedBigInteger('total_paisa');
            $table->unsignedBigInteger('carriage_paisa')->default(0);
            $table->string('note', 300)->nullable();
            $table->uuid('form_key');
            $table->timestampTz('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
        });

        Schema::create('hatch_sale_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('hatch_sale_id')->constrained('hatch_sales')->cascadeOnDelete();
            $table->foreignUuid('hatch_lot_id')->constrained('hatch_lots')->restrictOnDelete();
            $table->unsignedSmallInteger('line_no');
            // As it was said ("৩.৫ হাজার") and in the unit of the lot, without the extra ones.
            $table->decimal('said_qty', 14, 3);
            $table->string('said_unit', 10);
            $table->unsignedBigInteger('qty');
            $table->unsignedBigInteger('free_qty')->default(0);
            $table->unsignedBigInteger('rate_paisa');
            $table->unsignedBigInteger('amount_paisa');
            $table->timestamps();
            $table->unique(['hatch_sale_id', 'line_no']);
            $table->index('hatch_lot_id');
        });

        Schema::create('hatch_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('hatch_lot_id')->constrained('hatch_lots')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->date('day');
            // Grams of spawn or pieces of fry: signed.
            $table->bigInteger('qty');
            $table->foreignUuid('to_lot_id')->nullable()->constrained('hatch_lots')->nullOnDelete();
            $table->foreignUuid('hatch_sale_line_id')->nullable()->constrained('hatch_sale_lines')->nullOnDelete();
            // Into an own pond: the culture cycle, and what he says they are worth (in no book).
            $table->foreignUuid('livestock_batch_id')->nullable()->constrained('livestock_batches')->nullOnDelete();
            $table->unsignedBigInteger('worth_paisa')->nullable();
            $table->string('note', 200)->nullable();
            $table->uuid('form_key')->nullable();
            $table->timestampTz('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['hatch_lot_id', 'day']);
            $table->index('livestock_batch_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hatch_broods ADD CONSTRAINT hatch_broods_origin_check CHECK (origin IN ('river', 'own', 'hatchery', 'other'))");
            DB::statement("ALTER TABLE hatch_broods ADD CONSTRAINT hatch_broods_state_check CHECK (state IN ('here', 'away'))");
            DB::statement("ALTER TABLE hatch_brood_moves ADD CONSTRAINT hatch_brood_moves_kind_check CHECK (kind IN ('start', 'more', 'dead', 'sold', 'gone', 'count'))");
            DB::statement("ALTER TABLE hatch_runs ADD CONSTRAINT hatch_runs_state_check CHECK (state IN ('running', 'done', 'cancelled'))");
            DB::statement("ALTER TABLE hatch_costs ADD CONSTRAINT hatch_costs_source_check CHECK (source IN ('stock', 'bought', 'words'))");
            DB::statement('ALTER TABLE hatch_costs ADD CONSTRAINT hatch_costs_of_check CHECK ((hatch_run_id IS NULL) <> (hatch_brood_id IS NULL))');
            DB::statement("ALTER TABLE hatch_lots ADD CONSTRAINT hatch_lots_stage_check CHECK ((stage = 'spawn' AND unit = 'gram') OR (stage = 'fry' AND unit = 'piece'))");
            DB::statement("ALTER TABLE hatch_moves ADD CONSTRAINT hatch_moves_kind_check CHECK (kind IN ('made', 'nursed', 'sold', 'own_pond', 'dead', 'given', 'count'))");
            DB::statement("ALTER TABLE hatch_moves ADD CONSTRAINT hatch_moves_qty_check CHECK (CASE kind WHEN 'made' THEN qty > 0 WHEN 'count' THEN qty <> 0 ELSE qty < 0 END)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hatch_moves');
        Schema::dropIfExists('hatch_sale_lines');
        Schema::dropIfExists('hatch_sales');
        Schema::dropIfExists('hatch_lots');
        Schema::dropIfExists('hatch_costs');
        Schema::dropIfExists('hatch_runs');
        Schema::dropIfExists('hatch_brood_moves');
        Schema::dropIfExists('hatch_broods');
    }
};
