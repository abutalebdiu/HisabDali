<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M61.03 Sacks that go out of the cold storage: one going out is of one farmer, with
 * a line for each lot. took_from: from which rooms the sacks were taken, so that an
 * undo puts them back. Written only by ColdOuts\Support\OutDesk. Added by hand (batch 37).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cold_outs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('season_id')->constrained('cold_seasons')->restrictOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->unsignedInteger('out_no');
            $table->date('out_on');
            $table->string('taken_by', 120)->nullable(); // empty: the farmer himself
            // Why the sacks went although rent is owed.
            $table->string('owed_word', 200)->nullable();
            $table->string('note', 300)->nullable();
            $table->uuid('form_key');
            $table->timestamp('undone_at')->nullable();
            $table->string('undone_why', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['season_id', 'out_no']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'party_id']);
            $table->index(['business_id', 'out_on']);
        });

        Schema::create('cold_out_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('out_id')->constrained('cold_outs')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->constrained('cold_lots')->restrictOnDelete();
            $table->unsignedInteger('sacks');
            $table->jsonb('took_from');
            $table->timestamps();
            $table->unique(['out_id', 'lot_id']);
            $table->index('lot_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE cold_out_lines ADD CONSTRAINT cold_out_lines_check CHECK (sacks > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cold_out_lines');
        Schema::dropIfExists('cold_outs');
    }
};
