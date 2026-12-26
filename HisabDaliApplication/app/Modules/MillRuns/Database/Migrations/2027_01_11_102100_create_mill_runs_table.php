<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M61.01 Paddy dried or milled: one row, one operation (mill_run) and, when it
 * is done, one voucher (mill_run) whose lines say what came out and what it is
 * worth. A planned one has only its day and its quantity. Added by hand
 * (batch 37).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mill_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->string('kind', 10);
            $table->string('state', 10)->default('planned');
            $table->date('day');
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('qty', 14, 3);
            $table->unsignedSmallInteger('days')->nullable();
            $table->decimal('moisture_from', 4, 1)->nullable();
            $table->decimal('moisture_to', 4, 1)->nullable();
            $table->string('way', 20)->nullable();
            $table->string('note', 300)->nullable();
            $table->uuid('form_key');
            $table->string('undo_reason', 300)->nullable();
            $table->timestampTz('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE mill_runs ADD CONSTRAINT mill_runs_kind_check CHECK (kind IN ('dry', 'mill'))");
            DB::statement("ALTER TABLE mill_runs ADD CONSTRAINT mill_runs_state_check CHECK (state IN ('planned', 'done', 'undone', 'dropped'))");
            DB::statement('ALTER TABLE mill_runs ADD CONSTRAINT mill_runs_qty_check CHECK (qty > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mill_runs');
    }
};
