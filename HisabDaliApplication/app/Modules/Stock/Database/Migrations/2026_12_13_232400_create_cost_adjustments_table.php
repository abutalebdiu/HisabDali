<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M13.07 cost_adjustments: harvest cost true-ups at cycle completion
 * (BR-M13.07-08) and shortage revaluations (BR-M13.07-09). Each row keeps
 * the inputs of its arithmetic (FR-M13.07-13) and is the source of a
 * "cost_allocation" ledger entry. One true-up per completion:
 * UNIQUE (operation_id, kind, completion_seq).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cost_adjustments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // harvest_true_up, shortage_revaluation.
            $table->string('kind', 30);
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->nullOnDelete();
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            // The in-movement that refilled a shortage.
            $table->foreignUuid('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->unsignedSmallInteger('completion_seq')->nullable();
            $table->date('adjusted_on');
            // Signed: + adds value to stock, − takes it away.
            $table->bigInteger('amount_paisa');
            // C, M, Q, H_total ... or q, c, V (FR-M13.07-13).
            $table->jsonb('inputs')->default('{}');
            // posted, reversed.
            $table->string('status', 20)->default('posted');
            $table->uuid('journal_entry_id')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->unique(['operation_id', 'kind', 'completion_seq']);
            $table->index(['business_id', 'kind']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE cost_adjustments ADD CONSTRAINT cost_adjustments_kind_check CHECK (kind IN ('harvest_true_up', 'shortage_revaluation'))");
            DB::statement("ALTER TABLE cost_adjustments ADD CONSTRAINT cost_adjustments_status_check CHECK (status IN ('posted', 'reversed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_adjustments');
    }
};
