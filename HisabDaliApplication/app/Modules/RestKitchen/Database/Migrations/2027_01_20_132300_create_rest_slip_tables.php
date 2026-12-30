<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M82.02 Slips for the kitchen (batch 46): what is new since the last one, what was changed, what was called off. Written by App\Modules\RestKitchen\Support\Slips only. No price stands here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rest_slips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('order_id')->constrained('rest_orders')->cascadeOnDelete();
            $table->date('day');
            // Of the day, from 1.
            $table->unsignedInteger('no');
            $table->string('kind', 10)->default('new'); // new, change, cancel
            $table->string('state', 10)->default('waiting'); // waiting, cooking, ready, served
            // Why it was called off.
            $table->string('reason', 200)->nullable();
            $table->timestampTz('made_at');
            $table->timestampTz('cooking_at')->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->timestampTz('served_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'day', 'no']);
            $table->index(['business_id', 'state', 'made_at']);
            $table->index('order_id');
        });

        Schema::create('rest_slip_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('slip_id')->constrained('rest_slips')->cascadeOnDelete();
            $table->foreignUuid('order_line_id')->nullable()->constrained('rest_order_lines')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('name', 200);
            $table->unsignedInteger('qty');
            // Of a slip "new": called off since.
            $table->unsignedInteger('qty_off')->default(0);
            $table->string('note', 200)->nullable();
            $table->index(['slip_id', 'position']);
            $table->index('order_line_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE rest_slips ADD CONSTRAINT rest_slips_check CHECK (kind IN ('new', 'change', 'cancel') AND state IN ('waiting', 'cooking', 'ready', 'served'))");
            DB::statement('ALTER TABLE rest_slip_lines ADD CONSTRAINT rest_slip_lines_check CHECK (qty > 0 AND qty_off >= 0 AND qty_off <= qty)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_slip_lines');
        Schema::dropIfExists('rest_slips');
    }
};
