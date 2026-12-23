<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M46.02 What a printing press reckons with (batch 28): papers, machines and
 * the work after the printing. Generated with "php artisan hisab:crud
 * press_papers", "press_machines" and "press_finishes", then put together by
 * hand: money in paisa and null until the press has written it (never 0 by
 * itself), waste in 1/100 of a percent. Sizes of sheets in inches. Written
 * by App\Modules\PressRates\Support\Rates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('press_papers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->smallInteger('gsm')->nullable();
            $table->decimal('width', 7, 3);
            $table->decimal('height', 7, 3);
            $table->string('price_per', 10)->default('ream');
            $table->bigInteger('price_paisa')->nullable();
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->smallInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['business_id', 'active']);
        });

        Schema::create('press_machines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->decimal('max_width', 7, 3);
            $table->decimal('max_height', 7, 3);
            $table->decimal('min_width', 7, 3)->nullable();
            $table->decimal('min_height', 7, 3)->nullable();
            // Colours printed when a sheet goes through once.
            $table->smallInteger('colours')->default(1);
            $table->bigInteger('plate_paisa')->nullable();
            // For 1,000 impressions; the ink also for one colour.
            $table->bigInteger('run_paisa')->nullable();
            $table->bigInteger('ink_paisa')->nullable();
            $table->smallInteger('setup_sheets')->nullable();
            $table->integer('waste_bp')->nullable();
            $table->smallInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['business_id', 'active']);
        });

        Schema::create('press_finishes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('basis', 10)->default('piece');
            $table->bigInteger('price_paisa')->nullable();
            $table->smallInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['business_id', 'active']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE press_papers ADD CONSTRAINT press_papers_price_per_check CHECK (price_per IN ('ream', 'sheet'))");
            DB::statement("ALTER TABLE press_finishes ADD CONSTRAINT press_finishes_basis_check CHECK (basis IN ('sqin', 'piece', 'thousand', 'job'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('press_finishes');
        Schema::dropIfExists('press_machines');
        Schema::dropIfExists('press_papers');
    }
};
