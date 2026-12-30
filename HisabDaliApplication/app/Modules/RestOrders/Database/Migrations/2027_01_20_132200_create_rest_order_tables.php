<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M82.02 Orders of a restaurant (batch 46): at a table, a parcel or a
 * delivery. A line keeps the name and price of the day it was ordered. How
 * many went to the kitchen, were called off and stand on a bill is counted
 * on the line; rest_line_bills says on which bill. Written by
 * App\Modules\RestOrders\Support\Orders only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rest_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Day in Dhaka and the number that is called out on it, from 1 each day.
            $table->date('day');
            $table->unsignedInteger('token');
            // Number for ever.
            $table->unsignedInteger('number');
            $table->string('kind', 10); // table, parcel, delivery
            $table->foreignUuid('table_id')->nullable()->constrained('rest_tables');
            $table->foreignUuid('waiter_id')->nullable()->constrained('rest_waiters');
            $table->unsignedSmallInteger('guests')->nullable();
            $table->foreignUuid('party_id')->nullable()->constrained('parties');
            // Of a delivery: who takes it or where to, in a few words. No mobile number.
            $table->string('goes_to', 120)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('state', 10)->default('open'); // open, billed, cancelled
            // Its food went to another order (tables put together); no foreign key: the same table.
            $table->uuid('joined_into')->nullable()->index();
            $table->string('cancel_reason', 200)->nullable();
            $table->uuid('form_key');
            $table->timestampTz('opened_at');
            $table->timestampTz('closed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'number']);
            $table->unique(['business_id', 'day', 'token']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'day']);
            $table->index(['table_id', 'state']);
            $table->index('waiter_id');
            $table->index('party_id');
        });

        Schema::create('rest_order_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('order_id')->constrained('rest_orders')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignUuid('item_id')->constrained('items');
            // As they were when it was ordered.
            $table->string('name', 200);
            $table->bigInteger('price_paisa');
            $table->boolean('to_kitchen')->default(true);
            $table->unsignedInteger('qty');
            // For the cook: less hot.
            $table->string('note', 200)->nullable();
            $table->unsignedInteger('qty_sent')->default(0);
            $table->unsignedInteger('qty_cancelled')->default(0);
            $table->unsignedInteger('qty_billed')->default(0);
            $table->timestamps();
            $table->index(['order_id', 'position']);
            $table->index('item_id');
        });

        // Which bill took how much of a line, to give it back when the bill is taken back.
        Schema::create('rest_line_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('order_id')->constrained('rest_orders')->cascadeOnDelete();
            $table->foreignUuid('line_id')->constrained('rest_order_lines')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->unsignedInteger('qty');
            $table->timestamps();
            $table->unique(['voucher_id', 'line_id']);
            $table->index('line_id');
            $table->index('order_id');
        });

        // Forms that added food to an order: one that is sent twice adds once.
        Schema::create('rest_order_presses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('order_id')->constrained('rest_orders')->cascadeOnDelete();
            $table->uuid('form_key');
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index('order_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE rest_orders ADD CONSTRAINT rest_orders_check CHECK (kind IN ('table', 'parcel', 'delivery') AND state IN ('open', 'billed', 'cancelled') AND (kind = 'table') = (table_id IS NOT NULL))");
            DB::statement('ALTER TABLE rest_order_lines ADD CONSTRAINT rest_order_lines_check CHECK (qty > 0 AND price_paisa >= 0 AND qty_sent <= qty AND qty_cancelled + qty_billed <= qty AND qty_sent >= 0 AND qty_cancelled >= 0 AND qty_billed >= 0)');
            DB::statement('ALTER TABLE rest_line_bills ADD CONSTRAINT rest_line_bills_check CHECK (qty > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_order_presses');
        Schema::dropIfExists('rest_line_bills');
        Schema::dropIfExists('rest_order_lines');
        Schema::dropIfExists('rest_orders');
    }
};
