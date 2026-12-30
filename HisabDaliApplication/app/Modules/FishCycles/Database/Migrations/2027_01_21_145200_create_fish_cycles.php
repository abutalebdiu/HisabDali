<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M85.02 What only a fish farm knows of a cycle (batch 47), every stocking of
 * it (from where, how many, how they were counted, for how much) and moves of
 * fish from one pond to another. Name, days and state are the operation's,
 * the number of fish is the sum of livestock_records, money is in the books.
 * Added by hand; written by App\Modules\FishCycles\Support\{Cycles, Moves} only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fish_cycles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_batch_id')->unique()->constrained('livestock_batches')->cascadeOnDelete();
            // The weight of one fish he means to catch at, and about when.
            $table->integer('target_g')->nullable();
            $table->date('planned_end_on')->nullable();
            // The fish were in the pond before he began with HisabDali; what they had cost by then, as he says it. It is not in the books.
            $table->boolean('was_there')->default(false);
            $table->bigInteger('before_paisa')->nullable();
            $table->string('note', 500)->nullable();
            // Opened by mistake: it counts nowhere.
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('business_id');
        });

        Schema::create('fish_stockings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_batch_id')->constrained('livestock_batches')->cascadeOnDelete();
            $table->uuid('form_key');
            $table->date('done_on');
            // bought, own (from the own hatchery or nursery), free (given by somebody) or had (in the pond already).
            $table->string('origin', 6);
            // The hatchery or nursery, in words.
            $table->string('source', 120)->nullable();
            $table->foreignUuid('livestock_trade_id')->nullable()->constrained('livestock_trades')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 200)->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['livestock_batch_id', 'done_on']);
        });

        Schema::create('fish_stocking_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fish_stocking_id')->constrained('fish_stockings')->cascadeOnDelete();
            $table->smallInteger('line_no');
            $table->string('name', 60);
            $table->foreignUuid('livestock_batch_kind_id')->nullable()->constrained('livestock_batch_kinds')->nullOnDelete();
            // Pieces; kilos and pieces in a kilo when he told it that way.
            $table->integer('heads');
            $table->decimal('kg', 12, 3)->nullable();
            $table->decimal('per_kg', 12, 2)->nullable();
            // "২ ইঞ্চি", "আঙুলে": in words.
            $table->string('size', 60)->nullable();
            $table->integer('dead')->nullable();
            // Its part of the price; own_value_paisa is what he says fry of his own were worth (in no book).
            $table->bigInteger('amount_paisa')->nullable();
            $table->bigInteger('own_value_paisa')->nullable();
            $table->foreignUuid('livestock_record_id')->nullable()->constrained('livestock_records')->nullOnDelete();
            $table->foreignUuid('death_record_id')->nullable()->constrained('livestock_records')->nullOnDelete();
            // Of the own hatchery (M85.05): the lot, and the move that took the fry out of it.
            $table->uuid('hatch_lot_id')->nullable()->index();
            $table->uuid('hatch_move_id')->nullable();
            $table->timestamps();
            $table->unique(['fish_stocking_id', 'line_no']);
        });

        // Fish moved from a nursery pond to another pond: out of one cycle and into the other.
        Schema::create('fish_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('from_batch_id')->constrained('livestock_batches')->cascadeOnDelete();
            $table->foreignUuid('to_batch_id')->constrained('livestock_batches')->cascadeOnDelete();
            $table->date('done_on');
            // The cycle of the other pond began with this move.
            $table->boolean('opened')->default(false);
            // The days after a medicine go with the fish: the record that says so in the other pond.
            $table->foreignUuid('wait_record_id')->nullable()->constrained('livestock_records')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 200)->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index('from_batch_id');
            $table->index('to_batch_id');
        });

        Schema::create('fish_move_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fish_move_id')->constrained('fish_moves')->cascadeOnDelete();
            $table->smallInteger('line_no');
            $table->string('name', 60)->nullable();
            $table->integer('heads');
            $table->decimal('kg', 12, 3)->nullable();
            $table->foreignUuid('out_record_id')->constrained('livestock_records')->cascadeOnDelete();
            $table->foreignUuid('in_record_id')->constrained('livestock_records')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['fish_move_id', 'line_no']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE fish_cycles ADD CONSTRAINT fish_cycles_check CHECK (coalesce(target_g, 1) > 0 AND coalesce(before_paisa, 0) >= 0)');
            DB::statement("ALTER TABLE fish_stockings ADD CONSTRAINT fish_stockings_check CHECK (origin IN ('bought', 'own', 'free', 'had'))");
            DB::statement('ALTER TABLE fish_stocking_rows ADD CONSTRAINT fish_stocking_rows_check CHECK (heads > 0 AND coalesce(kg, 0) >= 0 AND coalesce(dead, 0) BETWEEN 0 AND heads AND coalesce(amount_paisa, 0) >= 0 AND coalesce(own_value_paisa, 0) >= 0)');
            DB::statement('ALTER TABLE fish_moves ADD CONSTRAINT fish_moves_check CHECK (from_batch_id <> to_batch_id)');
            DB::statement('ALTER TABLE fish_move_rows ADD CONSTRAINT fish_move_rows_check CHECK (heads > 0)');
        }
    }

    public function down(): void
    {
        foreach (['fish_move_rows', 'fish_moves', 'fish_stocking_rows', 'fish_stockings', 'fish_cycles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
