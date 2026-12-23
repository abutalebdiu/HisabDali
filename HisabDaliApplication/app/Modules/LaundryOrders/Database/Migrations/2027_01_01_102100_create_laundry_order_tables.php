<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M43.01 Clothes taken in by a laundry (batch 27). The order is an operation
 * of the type laundry_order (LO-…, status); this row has the same id and
 * keeps what needs a column of its own. Lines say what is done for which
 * price, pieces are the single clothes with a tag each. Orders are written
 * by App\Modules\LaundryOrders\Support\Orders, the state after intake by
 * App\Modules\LaundryWork\Support\Work, bill_id by LaundryBills.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laundry_orders', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Own running number of the business; it is the first half of every tag.
            $table->unsignedInteger('serial');
            // The highest number a piece of it ever had: a tag is never printed for two pieces.
            $table->unsignedSmallInteger('last_no')->default(0);
            // As operations.status, kept in step.
            $table->string('state', 10)->default('planned');
            $table->foreignUuid('party_id')->nullable()->constrained('parties');
            $table->string('customer_name', 100)->nullable();
            $table->string('mobile', 20)->nullable();
            // Days in Dhaka.
            $table->date('taken_on');
            $table->timestampTz('taken_at');
            $table->date('due_on');
            $table->timestampTz('due_at')->nullable();
            $table->boolean('express')->default(false);
            $table->bigInteger('express_paisa')->default(0);
            // The rule of the express charge as it was called when the order was taken.
            $table->string('express_name', 100)->nullable();
            $table->bigInteger('goods_paisa')->default(0);
            $table->bigInteger('carry_paisa')->default(0);
            // As SaleBuilder takes them (bill_discount_type, bill_discount_value), and what they come to.
            $table->string('discount_type', 10)->default('amount');
            $table->decimal('discount_value', 14, 2)->nullable();
            $table->bigInteger('discount_paisa')->default(0);
            // goods + express + carry - discount, before VAT.
            $table->bigInteger('total_paisa')->default(0);
            // Who agreed to a lower price or a discount, when there is one.
            $table->foreignUuid('discount_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            // No foreign keys: these tables are made by other modules (LaundryBills, LaundryTrips).
            $table->uuid('bill_id')->nullable()->index();
            $table->uuid('trip_id')->nullable()->index();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'serial']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'due_on']);
            $table->index(['business_id', 'taken_on']);
            $table->index(['party_id', 'taken_at']);
            $table->index(['business_id', 'mobile']);
        });

        Schema::create('laundry_order_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('laundry_orders')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            // With work by the kilo the garment is only told ("blanket") and may be empty.
            $table->foreignUuid('garment_id')->nullable()->constrained('laundry_garments');
            $table->foreignUuid('work_id')->constrained('laundry_works');
            $table->string('name', 200);
            $table->string('unit', 5)->default('piece');
            $table->decimal('qty', 10, 3);
            $table->unsignedSmallInteger('pieces');
            // Of the list on that day (null = nothing was offered) and what was agreed; amount = qty x price.
            $table->bigInteger('list_paisa')->nullable();
            $table->bigInteger('price_paisa');
            $table->bigInteger('amount_paisa');
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->index(['order_id', 'position']);
            $table->index('garment_id');
            $table->index('work_id');
        });

        Schema::create('laundry_pieces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('laundry_orders')->cascadeOnDelete();
            $table->foreignUuid('line_id')->constrained('laundry_order_lines')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('garment_id')->nullable()->constrained('laundry_garments');
            // Number in the order, never used again there: "123-4".
            $table->unsignedSmallInteger('no');
            $table->string('tag', 20);
            $table->string('state', 10)->default('in'); // in, working, done, given, missing, damaged
            // Key of the step it is at (M43.03).
            $table->string('step', 20)->nullable();
            $table->string('note', 200)->nullable();
            $table->timestampTz('given_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'tag']);
            $table->unique(['order_id', 'no']);
            $table->index('line_id');
            $table->index(['business_id', 'state', 'step']);
        });

        Schema::create('laundry_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('laundry_orders')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('path', 200);
            $table->unsignedInteger('bytes')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('order_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE laundry_orders ADD CONSTRAINT laundry_orders_state_check CHECK (state IN ('planned', 'active', 'ready', 'delivered', 'cancelled') AND id = operation_id AND discount_type IN ('amount', 'percent'))");
            DB::statement('ALTER TABLE laundry_orders ADD CONSTRAINT laundry_orders_money_check CHECK (goods_paisa >= 0 AND express_paisa >= 0 AND carry_paisa >= 0 AND discount_paisa >= 0 AND total_paisa = goods_paisa + express_paisa + carry_paisa - discount_paisa AND total_paisa >= 0)');
            DB::statement("ALTER TABLE laundry_order_lines ADD CONSTRAINT laundry_order_lines_check CHECK (qty > 0 AND pieces >= 1 AND price_paisa >= 0 AND amount_paisa >= 0 AND unit IN ('piece', 'kg'))");
            DB::statement("ALTER TABLE laundry_pieces ADD CONSTRAINT laundry_pieces_state_check CHECK (state IN ('in', 'working', 'done', 'given', 'missing', 'damaged'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laundry_photos');
        Schema::dropIfExists('laundry_pieces');
        Schema::dropIfExists('laundry_order_lines');
        Schema::dropIfExists('laundry_orders');
    }
};
