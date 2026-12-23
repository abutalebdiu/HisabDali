<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M45.04 The papers of materials of a contractor's sites: sent there, brought
 * back, moved from site to site, used, counted. What is on a site is always
 * read from the stock (stock_balances of its store); these rows say who
 * carried what, and are the source of the movements. Added by hand (batch 28).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('con_material_papers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('no');
            // send, back, move, use, count.
            $table->string('kind', 10);
            // The site it is about: where goods were sent to, brought back from, moved from, used or counted.
            $table->foreignUuid('project_id')->constrained('con_projects')->cascadeOnDelete();
            // move only: the other site.
            $table->foreignUuid('to_project_id')->nullable()->constrained('con_projects')->cascadeOnDelete();
            $table->foreignUuid('from_store_id')->constrained('stock_locations')->restrictOnDelete();
            $table->foreignUuid('to_store_id')->nullable()->constrained('stock_locations')->restrictOnDelete();
            $table->date('day');
            $table->string('carried_by', 80)->nullable();
            $table->string('vehicle', 80)->nullable();
            $table->string('note', 200)->nullable();
            // count: why something is missing.
            $table->string('loss_reason', 200)->nullable();
            // use and count: the voucher con_material.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            // The paper that sent the goods when they counted as used at once (key added below: the table has to be there first).
            $table->uuid('parent_id')->nullable();
            $table->string('state', 10)->default('done');
            $table->string('undo_reason', 250)->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'no']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['project_id', 'day']);
            $table->index(['to_project_id', 'day']);
            $table->index(['business_id', 'day']);
        });

        Schema::table('con_material_papers', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('con_material_papers')->nullOnDelete();
        });

        Schema::create('con_material_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('paper_id')->constrained('con_material_papers')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignUuid('unit_id')->constrained('units')->restrictOnDelete();
            // moved, use, loss, same (counted, nothing missing).
            $table->string('part', 10);
            $table->decimal('qty', 14, 3);
            $table->decimal('qty_base', 14, 3);
            // count: what the books said and what was there.
            $table->decimal('book_base', 14, 3)->nullable();
            $table->decimal('counted_base', 14, 3)->nullable();
            $table->bigInteger('cost_paisa')->default(0);
            $table->unsignedSmallInteger('line_no');
            $table->timestamps();
            $table->index(['paper_id', 'line_no']);
            $table->index(['business_id', 'item_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE con_material_papers ADD CONSTRAINT con_material_papers_kind CHECK (kind IN ('send', 'back', 'move', 'use', 'count'))");
            DB::statement("ALTER TABLE con_material_papers ADD CONSTRAINT con_material_papers_state CHECK (state IN ('done', 'undone'))");
            DB::statement("ALTER TABLE con_material_lines ADD CONSTRAINT con_material_lines_part CHECK (part IN ('moved', 'use', 'loss', 'same'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('con_material_lines');
        Schema::dropIfExists('con_material_papers');
    }
};
