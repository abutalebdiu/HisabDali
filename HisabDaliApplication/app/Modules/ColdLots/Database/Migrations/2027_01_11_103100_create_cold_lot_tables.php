<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M61.02 Sacks of farmers in a cold storage: a lot is what one farmer brought in at
 * once. The sacks are never stock and never money of the storage. cold_places says
 * how many sacks of a lot lie in which room NOW (their sum is what is left of the
 * lot); it is written together with every row of cold_moves, cold_counts and
 * cold_out_lines. Written only by ColdLots\Support\LotDesk and
 * ColdOuts\Support\OutDesk. Added by hand (batch 37).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cold_lots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('season_id')->constrained('cold_seasons')->restrictOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            // The room they came into; where they lie now: cold_places.
            $table->foreignUuid('room_id')->constrained('cold_rooms')->restrictOnDelete();
            $table->unsignedInteger('lot_no');
            $table->unsignedInteger('slip_no');
            $table->string('goods', 80);
            $table->string('variety', 80)->nullable();
            $table->unsignedInteger('sacks');
            // Of all sacks together.
            $table->decimal('kilos', 12, 3)->nullable();
            $table->string('mark', 120)->nullable();
            $table->date('in_on');
            // Rent of a sack agreed with the slip; empty: none was set yet, then the rates of the season count.
            $table->bigInteger('rent_paisa')->nullable();
            $table->string('note', 300)->nullable();
            $table->unsignedSmallInteger('slip_copies')->default(0);
            $table->uuid('form_key');
            $table->timestamp('undone_at')->nullable();
            $table->string('undone_why', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['season_id', 'lot_no']);
            $table->unique(['season_id', 'slip_no']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'party_id']);
            $table->index(['business_id', 'in_on']);
        });

        Schema::create('cold_places', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->constrained('cold_lots')->cascadeOnDelete();
            $table->foreignUuid('room_id')->constrained('cold_rooms')->restrictOnDelete();
            $table->string('place', 120)->nullable();
            $table->unsignedInteger('sacks');
            $table->timestamps();
            $table->unique(['lot_id', 'room_id']);
            $table->index(['business_id', 'room_id']);
        });

        Schema::create('cold_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->constrained('cold_lots')->cascadeOnDelete();
            $table->foreignUuid('from_room_id')->constrained('cold_rooms')->restrictOnDelete();
            $table->foreignUuid('to_room_id')->constrained('cold_rooms')->restrictOnDelete();
            $table->unsignedInteger('sacks');
            $table->string('place', 120)->nullable();
            $table->date('moved_on');
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('lot_id');
        });

        Schema::create('cold_counts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->constrained('cold_lots')->cascadeOnDelete();
            $table->foreignUuid('room_id')->constrained('cold_rooms')->restrictOnDelete();
            $table->string('kind', 10); // less, spoilt, found
            $table->unsignedInteger('sacks');
            $table->string('word', 200);
            $table->date('counted_on');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('lot_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE cold_lots ADD CONSTRAINT cold_lots_check CHECK (sacks > 0 AND (rent_paisa IS NULL OR rent_paisa >= 0))');
            DB::statement('ALTER TABLE cold_moves ADD CONSTRAINT cold_moves_check CHECK (sacks > 0 AND from_room_id <> to_room_id)');
            DB::statement("ALTER TABLE cold_counts ADD CONSTRAINT cold_counts_check CHECK (sacks > 0 AND kind IN ('less', 'spoilt', 'found'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cold_counts');
        Schema::dropIfExists('cold_moves');
        Schema::dropIfExists('cold_places');
        Schema::dropIfExists('cold_lots');
    }
};
