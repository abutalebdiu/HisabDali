<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M77.04 Reagents and kits of a diagnostic centre (batch 45), the way of the
 * cosmetics of a salon (2026_12_31_110200).
 *
 * diag_reagents: what the centre has to know of an item (M09).
 * diag_test_supplies: what one test uses up on average.
 * diag_reagent_uses: what the tests of one bill used, or what was written by
 *   hand (opened, spoilt, control run). It waits (ask) for a yes, or its
 *   lines are taken at once.
 * diag_reagent_use_lines: each item of it, planned and really taken.
 *
 * Written only by App\Modules\DiagReagents\Support\{Reagents, TestSupplies,
 * Uses}. Never says whose test.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diag_reagents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->unique()->constrained('items')->cascadeOnDelete();
            // reagent, kit, tube, film, other
            $table->string('kind', 8);
            $table->boolean('keep_cool')->default(false);
            // About how many tests one pack, or one piece where there is no pack, gives.
            $table->unsignedInteger('tests_each')->nullable();
            $table->string('company_name', 100)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('business_id');
        });

        Schema::create('diag_test_supplies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('test_id')->constrained('diag_tests')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->decimal('qty', 12, 3);
            $table->foreignUuid('unit_id')->constrained('units');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['test_id', 'item_id']);
            $table->index('item_id');
        });

        Schema::create('diag_reagent_uses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Empty: written by hand.
            $table->foreignUuid('bill_id')->nullable()->constrained('diag_bills')->cascadeOnDelete();
            // The day the papers were ready, or it was used by hand; tests of a bill ready on two days make two rows.
            $table->date('day');
            // ask, done, short (some of it was not in the stock), skipped (nothing used), undone
            $table->string('state', 8);
            // By hand: opened, spoilt, control, other
            $table->string('why', 8)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->unique(['bill_id', 'day']);
            $table->index(['business_id', 'day']);
            $table->index(['business_id', 'state']);
        });

        Schema::create('diag_reagent_use_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('use_id')->constrained('diag_reagent_uses')->cascadeOnDelete();
            $table->foreignUuid('bill_line_id')->nullable()->constrained('diag_bill_lines')->cascadeOnDelete();
            $table->foreignUuid('test_id')->nullable()->constrained('diag_tests')->nullOnDelete();
            $table->foreignUuid('item_id')->constrained('items');
            $table->foreignUuid('unit_id')->constrained('units');
            $table->decimal('planned_qty', 12, 3)->default(0);
            $table->decimal('planned_base', 14, 3)->default(0);
            $table->decimal('qty', 12, 3);
            $table->decimal('qty_base', 14, 3);
            // wait, taken, short, off (0 was used), undone
            $table->string('state', 6);
            // Why it was not taken: stock, lot
            $table->string('why', 8)->nullable();
            $table->bigInteger('cost_paisa')->default(0);
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->timestamps();
            $table->index('use_id');
            $table->index('bill_line_id');
            $table->index(['business_id', 'item_id']);
            $table->index('test_id');
            $table->index('voucher_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE diag_reagents ADD CONSTRAINT diag_reagents_check CHECK (kind IN ('reagent', 'kit', 'tube', 'film', 'other') AND (tests_each IS NULL OR tests_each > 0))");
            DB::statement('ALTER TABLE diag_test_supplies ADD CONSTRAINT diag_test_supplies_check CHECK (qty > 0)');
            DB::statement("ALTER TABLE diag_reagent_uses ADD CONSTRAINT diag_reagent_uses_check CHECK (state IN ('ask', 'done', 'short', 'skipped', 'undone') AND (why IS NULL OR why IN ('opened', 'spoilt', 'control', 'other')) AND ((bill_id IS NULL) = (why IS NOT NULL)))");
            DB::statement("ALTER TABLE diag_reagent_use_lines ADD CONSTRAINT diag_reagent_use_lines_check CHECK (state IN ('wait', 'taken', 'short', 'off', 'undone') AND qty >= 0 AND qty_base >= 0 AND planned_qty >= 0 AND cost_paisa >= 0 AND (state <> 'taken' OR voucher_id IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('diag_reagent_use_lines');
        Schema::dropIfExists('diag_reagent_uses');
        Schema::dropIfExists('diag_test_supplies');
        Schema::dropIfExists('diag_reagents');
    }
};
