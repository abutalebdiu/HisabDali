<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M83.04 Medicine a pharmacy gives back to its company (batch 46).
 *
 * med_returns: one paper for one company or distributor. It stands while its
 *   voucher med_return stands.
 * med_return_lines: a lot and how much of it was given, with what it cost
 *   when it left the shop.
 * med_return_answers: what the company said on one day (voucher
 *   med_return_end). A paper may have several.
 * med_return_answer_lines: how much of which line that answer was about, and
 *   the part of the cost it settles.
 *
 * Written only by App\Modules\MedReturns\Support\Returns. Words of no person:
 * given_to is a name the shop typed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('med_returns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            $table->unsignedInteger('number');
            $table->date('given_on');
            $table->string('given_to', 100)->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'number']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'party_id']);
            $table->index(['business_id', 'given_on']);
        });

        Schema::create('med_return_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('med_return_id')->constrained('med_returns')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignUuid('item_id')->constrained('items');
            $table->foreignUuid('lot_id')->constrained('lots');
            $table->foreignUuid('stock_location_id')->constrained('stock_locations');
            $table->foreignUuid('unit_id')->constrained('units');
            $table->decimal('qty', 14, 3);
            $table->decimal('qty_base', 14, 3);
            // over (out of date), soon (soon out of date), spoilt
            $table->string('why', 6);
            $table->bigInteger('cost_paisa')->default(0);
            $table->timestamps();
            $table->unique(['med_return_id', 'line_no']);
            $table->index('lot_id');
            $table->index('item_id');
        });

        Schema::create('med_return_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('med_return_id')->constrained('med_returns')->cascadeOnDelete();
            $table->date('answered_on');
            $table->string('note', 300)->nullable();
            $table->bigInteger('less_paisa')->default(0);
            $table->bigInteger('cash_paisa')->default(0);
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index('med_return_id');
            $table->index(['business_id', 'answered_on']);
        });

        Schema::create('med_return_answer_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('answer_id')->constrained('med_return_answers')->cascadeOnDelete();
            $table->foreignUuid('line_id')->constrained('med_return_lines')->cascadeOnDelete();
            // money (less or cash), goods (other goods came), lost (they do not take it), back (it came back to the shop)
            $table->string('how', 5);
            $table->decimal('qty_base', 14, 3);
            $table->bigInteger('cost_paisa')->default(0);
            // What came instead (goods): so much of the same medicine, worth so much, of this batch.
            $table->decimal('came_base', 14, 3)->nullable();
            $table->bigInteger('came_paisa')->nullable();
            $table->string('came_lot', 40)->nullable();
            $table->date('came_expires_on')->nullable();
            $table->timestamps();
            $table->unique(['answer_id', 'line_id']);
            $table->index('line_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE med_return_lines ADD CONSTRAINT med_return_lines_check CHECK (why IN ('over', 'soon', 'spoilt') AND qty > 0 AND qty_base > 0 AND cost_paisa >= 0)");
            DB::statement('ALTER TABLE med_return_answers ADD CONSTRAINT med_return_answers_check CHECK (less_paisa >= 0 AND cash_paisa >= 0)');
            DB::statement("ALTER TABLE med_return_answer_lines ADD CONSTRAINT med_return_answer_lines_check CHECK (how IN ('money', 'goods', 'lost', 'back') AND qty_base > 0 AND cost_paisa >= 0 AND ((how = 'goods') = (came_base IS NOT NULL)) AND (came_base IS NULL OR (came_base > 0 AND came_paisa >= 0)))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('med_return_answer_lines');
        Schema::dropIfExists('med_return_answers');
        Schema::dropIfExists('med_return_lines');
        Schema::dropIfExists('med_returns');
    }
};
