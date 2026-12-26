<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M61.03 Rent of sacks. The money is an ordinary sale of the service "rent of the
 * cold storage"; cold_bills keeps for which going out or season it is, and
 * cold_rent_lines for how many sacks of which lot. A sack pays once: the sum of the
 * lines that stand is never more than the sacks of the lot (Support\Rents, under a
 * lock of the lot), and two presses at once meet at the unique index of lot and
 * part. Added by hand (batch 37).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cold_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('season_id')->constrained('cold_seasons')->restrictOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignUuid('out_id')->nullable()->constrained('cold_outs')->restrictOnDelete();
            // The sale (SL-...): number, money and dues are there.
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->string('kind', 10); // out, season
            $table->date('day');
            $table->unsignedInteger('sacks');
            $table->uuid('form_key');
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'party_id']);
            $table->index(['season_id', 'party_id']);
            $table->index('out_id');
        });

        Schema::create('cold_rent_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('cold_bills')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->constrained('cold_lots')->restrictOnDelete();
            $table->foreignUuid('voucher_line_id')->nullable()->constrained('voucher_lines')->nullOnDelete();
            // The how manieth bill of this lot, counted over the bills that stand.
            $table->unsignedSmallInteger('part');
            $table->unsignedInteger('sacks');
            $table->bigInteger('rent_paisa'); // of one sack
            $table->boolean('stands')->default(true);
            $table->timestamps();
            $table->index('lot_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE cold_bills ADD CONSTRAINT cold_bills_kind_check CHECK (kind IN ('out', 'season'))");
            DB::statement('CREATE UNIQUE INDEX cold_bills_one_per_out ON cold_bills (out_id) WHERE undone_at IS NULL AND out_id IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX cold_bills_once ON cold_bills (business_id, form_key, party_id)');
            DB::statement('ALTER TABLE cold_rent_lines ADD CONSTRAINT cold_rent_lines_check CHECK (sacks > 0 AND rent_paisa >= 0)');
            DB::statement('CREATE UNIQUE INDEX cold_rent_lines_once ON cold_rent_lines (lot_id, part) WHERE stands');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cold_rent_lines');
        Schema::dropIfExists('cold_bills');
    }
};
