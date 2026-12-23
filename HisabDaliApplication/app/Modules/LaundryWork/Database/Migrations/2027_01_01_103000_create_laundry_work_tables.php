<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M43.03 What was done with clothes after they were taken in (batch 27).
 * laundry_moves is one press on one order (a step, ready, handed over, not
 * found, spoilt, found again); laundry_move_pieces says for each piece where
 * it was and where it went, so the last press can be taken back. Written only
 * by App\Modules\LaundryWork\Support\Work, together with state and step of
 * laundry_pieces and laundry_orders. ready_at and delivered_at stand on the
 * order for the lists and the report.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laundry_orders', function (Blueprint $table) {
            // When the last piece was done (null while something is still being worked on), and when the last one was handed over.
            $table->timestampTz('ready_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->index(['business_id', 'ready_at']);
        });

        Schema::create('laundry_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('laundry_orders')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Running number inside the order: the greatest one that stands is the last press.
            $table->unsignedInteger('no');
            $table->string('kind', 10); // step, ready, give, missing, damaged, found
            $table->string('step', 20)->nullable();
            $table->unsignedSmallInteger('pieces');
            // Who took the clothes, a word about a piece.
            $table->string('person', 100)->nullable();
            $table->string('note', 200)->nullable();
            // A delivery that handed them over (LaundryTrips makes that table later).
            $table->uuid('trip_id')->nullable()->index();
            $table->uuid('form_key')->nullable();
            $table->timestampTz('made_at');
            $table->foreignUuid('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['order_id', 'no']);
            $table->unique(['order_id', 'form_key']);
            $table->index(['business_id', 'made_at']);
        });

        Schema::create('laundry_move_pieces', function (Blueprint $table) {
            $table->foreignUuid('move_id')->constrained('laundry_moves')->cascadeOnDelete();
            $table->foreignUuid('piece_id')->constrained('laundry_pieces')->cascadeOnDelete();
            $table->string('from_state', 10);
            $table->string('from_step', 20)->nullable();
            $table->string('to_state', 10);
            $table->string('to_step', 20)->nullable();
            $table->primary(['move_id', 'piece_id']);
            $table->index('piece_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE laundry_moves ADD CONSTRAINT laundry_moves_kind_check CHECK (kind IN ('step', 'ready', 'give', 'missing', 'damaged', 'found') AND (kind = 'step') = (step IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laundry_move_pieces');
        Schema::dropIfExists('laundry_moves');

        if (Schema::hasColumn('laundry_orders', 'ready_at')) {
            Schema::table('laundry_orders', function (Blueprint $table) {
                $table->dropIndex(['business_id', 'ready_at']);
                $table->dropColumn(['ready_at', 'delivered_at']);
            });
        }
    }
};
