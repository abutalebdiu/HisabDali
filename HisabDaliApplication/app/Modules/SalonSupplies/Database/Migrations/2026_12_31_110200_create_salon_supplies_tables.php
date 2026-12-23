<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M42.05 Cosmetics out of the stock used on customers (batch 26).
 *
 * salon_service_supplies: what a service uses up on average.
 * salon_uses: what was used for one bill, or written by hand; a bill waits
 *   (ask) until somebody says yes, or its lines are taken at once.
 * salon_use_lines: each item of it, planned and really taken; a line whose
 *   voucher is empty was not taken out of the stock (short, or left out).
 *
 * Written only by App\Modules\SalonSupplies\Support\{Recipes, Usage}.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salon_service_supplies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('service_id')->constrained('salon_services')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->decimal('qty', 12, 3);
            $table->foreignUuid('unit_id')->constrained('units');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['service_id', 'item_id']);
            $table->index('item_id');
        });

        Schema::create('salon_uses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Empty: written by hand (a bottle was opened).
            $table->foreignUuid('salon_bill_id')->nullable()->unique()->constrained('salon_bills')->cascadeOnDelete();
            $table->date('day');
            // ask, done, short (some of it was not in the stock), skipped (nothing used), undone
            $table->string('state', 8);
            $table->string('note', 200)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
            $table->index(['business_id', 'state']);
        });

        Schema::create('salon_use_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('use_id')->constrained('salon_uses')->cascadeOnDelete();
            $table->foreignUuid('salon_bill_line_id')->nullable()->constrained('salon_bill_lines')->cascadeOnDelete();
            $table->foreignUuid('service_id')->nullable()->constrained('salon_services')->nullOnDelete();
            $table->foreignUuid('staff_id')->nullable()->constrained('salon_staff')->nullOnDelete();
            $table->foreignUuid('item_id')->constrained('items');
            $table->foreignUuid('unit_id')->constrained('units');
            // What the service takes on average, and what was used, in the unit of the line; the last in the base unit of the item.
            $table->decimal('planned_qty', 12, 3)->default(0);
            $table->decimal('planned_base', 14, 3)->default(0);
            $table->decimal('qty', 12, 3);
            $table->decimal('qty_base', 14, 3);
            // wait, taken, short, off (0 was used), undone
            $table->string('state', 6);
            // Why it was not taken: stock, lot, other.
            $table->string('why', 8)->nullable();
            $table->bigInteger('cost_paisa')->default(0);
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->timestamps();
            $table->index('use_id');
            $table->index(['business_id', 'item_id']);
            $table->index('service_id');
            $table->index('voucher_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE salon_service_supplies ADD CONSTRAINT salon_service_supplies_check CHECK (qty > 0)');
            DB::statement("ALTER TABLE salon_uses ADD CONSTRAINT salon_uses_check CHECK (state IN ('ask', 'done', 'short', 'skipped', 'undone'))");
            DB::statement("ALTER TABLE salon_use_lines ADD CONSTRAINT salon_use_lines_check CHECK (state IN ('wait', 'taken', 'short', 'off', 'undone') AND qty >= 0 AND qty_base >= 0 AND planned_qty >= 0 AND cost_paisa >= 0 AND (state <> 'taken' OR voucher_id IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('salon_use_lines');
        Schema::dropIfExists('salon_uses');
        Schema::dropIfExists('salon_service_supplies');
    }
};
