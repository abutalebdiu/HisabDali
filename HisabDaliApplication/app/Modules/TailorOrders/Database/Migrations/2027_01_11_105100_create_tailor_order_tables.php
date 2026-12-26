<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M62.02, M62.03 Orders of a tailor (batch 37): an operation tailor_order with
 * the same id, its kinds of clothes, the single pieces with their tag
 * ("123-2") and step, and what was billed when pieces were handed over. The
 * customer is always a party: no mobile here. The cloth out of the shop's
 * stock is an ordinary sale (cloth_voucher_id); money is read from the
 * vouchers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tailor_orders', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Own running number of the business; it is the first half of every tag.
            $table->unsignedInteger('serial');
            // The highest number a piece of it ever had: a tag is never used for two pieces.
            $table->unsignedSmallInteger('last_no')->default(0);
            // As operations.status, kept in step.
            $table->string('state', 10)->default('planned');
            $table->foreignUuid('party_id')->constrained('parties');
            // Days in Dhaka.
            $table->date('taken_on');
            $table->timestampTz('taken_at');
            $table->date('trial_on')->nullable();
            $table->date('due_on');
            $table->boolean('urgent')->default(false);
            $table->bigInteger('urgent_paisa')->default(0);
            // Sewing: of all pieces, the discount on it, and what is left with the urgent charge (before VAT).
            $table->bigInteger('sewing_paisa')->default(0);
            $table->string('discount_type', 10)->default('amount');
            $table->decimal('discount_value', 14, 2)->nullable();
            $table->bigInteger('discount_paisa')->default(0);
            $table->foreignUuid('discount_by')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('total_paisa')->default(0);
            // The sale of cloth out of the stock, made with the order.
            $table->foreignUuid('cloth_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestampTz('ready_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'serial']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'due_on']);
            $table->index(['business_id', 'state', 'trial_on']);
            $table->index(['business_id', 'taken_on']);
            $table->index(['party_id', 'taken_on']);
        });

        Schema::create('tailor_order_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('tailor_orders')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignUuid('garment_id')->constrained('tailor_garments');
            // As it was called on that day, in Bangla.
            $table->string('name', 60);
            $table->string('for_whom', 60)->default('');
            $table->unsignedSmallInteger('pieces');
            // Of the list on that day (null = none was set) and what was agreed, for one.
            $table->bigInteger('list_paisa')->nullable();
            $table->bigInteger('price_paisa');
            $table->string('model', 300)->nullable();
            // own: the customer's; shop: out of the stock, sold with the order.
            $table->string('cloth', 5)->default('own');
            $table->string('cloth_words', 200)->nullable();
            // A small piece of the cloth is kept with the order.
            $table->boolean('swatch')->default(false);
            $table->foreignUuid('cloth_item_id')->nullable()->constrained('items')->nullOnDelete();
            // Encrypted copy of the measurements of that day; goes with those of the customer.
            $table->text('figures')->nullable();
            $table->date('measured_on')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'position']);
            $table->index('garment_id');
        });

        Schema::create('tailor_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('tailor_orders')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // delivery: pieces handed over; work: work on an order that was called off.
            $table->string('kind', 10)->default('delivery');
            // The sale; null = nothing was to be paid for these pieces.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->string('state', 10)->default('open'); // open, reversed
            $table->date('billed_on');
            $table->unsignedSmallInteger('pieces')->default(0);
            $table->bigInteger('sewing_paisa')->default(0);
            $table->bigInteger('urgent_paisa')->default(0);
            $table->bigInteger('discount_paisa')->default(0);
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reversed_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['order_id', 'state']);
            $table->index(['business_id', 'billed_on']);
        });

        Schema::create('tailor_pieces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('tailor_orders')->cascadeOnDelete();
            $table->foreignUuid('line_id')->constrained('tailor_order_lines')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Number in the order, never used again there: "123-2".
            $table->unsignedSmallInteger('no');
            $table->string('tag', 20);
            // new, cut, sew, trial, fix, done, given
            $table->string('step', 10)->default('new');
            // Who sews it: a name, and the member of the staff when it is one (wages by the piece are M62.04).
            $table->string('worker_name', 60)->nullable();
            $table->foreignUuid('worker_party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->timestampTz('tried_at')->nullable();
            // What to change after the trial or a fitting.
            $table->string('fix_note', 300)->nullable();
            $table->foreignUuid('bill_id')->nullable()->constrained('tailor_bills')->nullOnDelete();
            // First time it was handed over; stays when it comes back for a fitting.
            $table->timestampTz('given_at')->nullable();
            // How often it came back for a fitting.
            $table->unsignedSmallInteger('back_count')->default(0);
            $table->timestamps();
            $table->unique(['business_id', 'tag']);
            $table->unique(['order_id', 'no']);
            $table->index('line_id');
            $table->index('bill_id');
            $table->index(['business_id', 'step']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE tailor_orders ADD CONSTRAINT tailor_orders_check CHECK (state IN ('planned', 'active', 'ready', 'delivered', 'cancelled') AND id = operation_id AND discount_type IN ('amount', 'percent') AND sewing_paisa >= 0 AND urgent_paisa >= 0 AND discount_paisa >= 0 AND total_paisa >= 0 AND total_paisa = sewing_paisa + urgent_paisa - discount_paisa)");
            DB::statement("ALTER TABLE tailor_order_lines ADD CONSTRAINT tailor_order_lines_check CHECK (pieces >= 1 AND price_paisa >= 0 AND cloth IN ('own', 'shop'))");
            DB::statement("ALTER TABLE tailor_bills ADD CONSTRAINT tailor_bills_check CHECK (kind IN ('delivery', 'work') AND state IN ('open', 'reversed'))");
            DB::statement("ALTER TABLE tailor_pieces ADD CONSTRAINT tailor_pieces_check CHECK (step IN ('new', 'cut', 'sew', 'trial', 'fix', 'done', 'given'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tailor_pieces');
        Schema::dropIfExists('tailor_bills');
        Schema::dropIfExists('tailor_order_lines');
        Schema::dropIfExists('tailor_orders');
    }
};
