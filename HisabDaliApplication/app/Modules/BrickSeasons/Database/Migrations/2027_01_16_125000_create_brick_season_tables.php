<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M72.01 Seasons of a brick kiln with the three steps of the work: raw bricks
 * made (or lost, or counted) in the field, rounds loaded and burnt, and what
 * was taken out. No balance is stored: all are sums of these rows. Generated
 * by "php artisan hisab:crud brick_seasons", then hand-edited (batch 42).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brick_seasons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->string('name', 60);
            $table->date('starts_on');
            // As planned; closed_on is the day it really ended.
            $table->date('ends_on')->nullable();
            $table->text('note')->nullable();
            $table->string('state', 10)->default('planned');
            // Why it was closed with bricks left, called off or opened again.
            $table->string('reason', 300)->nullable();
            $table->date('closed_on')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'starts_on']);
        });
        // One season is worked in at a time; a planned one may stand beside it.
        DB::statement("create unique index brick_seasons_one_running on brick_seasons (business_id) where state = 'running'");

        Schema::create('brick_raws', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('season_id')->constrained('brick_seasons')->cascadeOnDelete();
            // made (+), lost (-) or count (the difference to what was counted in the field, + or -)
            $table->string('kind', 10);
            $table->date('day');
            $table->bigInteger('qty');
            // kind count: how many he counted
            $table->unsignedBigInteger('counted')->nullable();
            // kind lost: rain, broken, other
            $table->string('why', 10)->nullable();
            $table->string('words', 200)->nullable();
            $this->who($table);
        });

        Schema::create('brick_lots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('season_id')->constrained('brick_seasons')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('day');
            $table->bigInteger('qty');
            $table->date('fire_on')->nullable();
            $table->date('out_on')->nullable();
            $table->string('words', 200)->nullable();
            // Less came out than went in: nothing more is taken out of it, with a word why.
            $table->date('closed_on')->nullable();
            $table->string('close_reason', 300)->nullable();
            $this->who($table);
        });
        DB::statement('create unique index brick_lots_number on brick_lots (season_id, number) where undone_at is null');

        Schema::create('brick_outs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('season_id')->constrained('brick_seasons')->cascadeOnDelete();
            $table->foreignUuid('lot_id')->constrained('brick_lots')->cascadeOnDelete();
            $table->date('day');
            $table->bigInteger('good')->default(0);
            $table->bigInteger('broken')->default(0);
            $table->string('words', 200)->nullable();
            $this->who($table);
            $table->index(['lot_id', 'day']);
        });
    }

    public function down(): void
    {
        foreach (['brick_outs', 'brick_lots', 'brick_raws', 'brick_seasons'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** Who did it (a sardar with his team, or somebody of the staff), who wrote it, and whether it was taken back. */
    private function who(Blueprint $table): void
    {
        $table->foreignUuid('party_id')->nullable()->constrained('parties')->restrictOnDelete();
        $table->boolean('contract')->default(false);
        $table->uuid('form_key');
        $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestampTz('undone_at')->nullable();
        $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
        $table->string('undo_reason', 300)->nullable();
        $table->timestamps();
        $table->unique(['business_id', 'form_key']);
        $table->index(['season_id', 'day']);
        $table->index('party_id');
    }
};
