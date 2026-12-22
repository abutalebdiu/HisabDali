<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M17.03, M17.06, M17.07 What an online order needs after it left the shop.
 * Added by hand (batch 13): the buyer's whole order it is part of, whether
 * it reached the buyer (delivered) or came back (came_back), its money
 * apart from its state (payment_state), the entries it made in the seller's
 * books and its time limits. Orders placed before this batch get the limits
 * they would have had.
 */
return new class extends Migration
{
    private const STATES = "'new', 'accepted', 'packed', 'handed_over', 'delivered', 'picked_up', 'came_back', 'refused', 'cancelled'";

    private const OLD_STATES = "'new', 'accepted', 'packed', 'handed_over', 'picked_up', 'refused', 'cancelled'";

    public function up(): void
    {
        Schema::table('seller_orders', function (Blueprint $table) {
            $table->foreignUuid('shop_order_id')->nullable()->after('business_id')->constrained('shop_orders')->restrictOnDelete();
            // due = the seller does not have the money yet; paid = they do.
            $table->string('payment_state', 10)->default('due');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            // The buyer pressed "I have it"; the seller still closes the order.
            $table->timestamp('buyer_got_at')->nullable();
            // Not answered by then: the system calls it off. Null = never.
            $table->timestamp('answer_by')->nullable();
            // Must be with the buyer by then (for pickup: fetched by then, counted from packing).
            $table->timestamp('deliver_by')->nullable();
            // The seller was told it is late, and HisabDali's admins see it, since.
            $table->timestamp('late_told_at')->nullable();
            $table->timestamp('overdue_at')->nullable();
            // The delivery charge as income, and the money that came after the goods.
            $table->foreignUuid('delivery_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('payment_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();

            $table->index('shop_order_id');
            $table->index(['state', 'answer_by']);
            $table->index(['state', 'deliver_by']);
        });

        Schema::table('seller_order_lines', function (Blueprint $table) {
            // The product's return rule when it was ordered (M17.04).
            $table->string('return_rule', 20)->default('on_delivery');
        });

        DB::table('seller_orders')->where('state', 'picked_up')->update(['payment_state' => 'paid', 'paid_at' => DB::raw('left_at'), 'delivered_at' => DB::raw('left_at')]);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("UPDATE seller_orders SET answer_by = placed_at + interval '48 hours', deliver_by = placed_at + interval '10 days' WHERE state IN ('new', 'accepted', 'packed', 'handed_over')");
            DB::statement('UPDATE seller_order_lines l SET return_rule = o.return_rule FROM online_listings o WHERE o.id = l.online_listing_id');
            DB::statement('ALTER TABLE seller_orders DROP CONSTRAINT IF EXISTS seller_orders_state_check');
            DB::statement('ALTER TABLE seller_orders ADD CONSTRAINT seller_orders_state_check CHECK (state IN ('.self::STATES.'))');
            DB::statement("ALTER TABLE seller_orders ADD CONSTRAINT seller_orders_payment_check CHECK (payment_state IN ('due', 'paid'))");
            DB::statement("ALTER TABLE seller_order_lines ADD CONSTRAINT seller_order_lines_return_rule_check CHECK (return_rule IN ('none', 'on_delivery', 'days_3', 'days_7'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // The states of this batch in words the old check knows.
            DB::table('seller_orders')->where('state', 'delivered')->update(['state' => 'handed_over']);
            DB::table('seller_orders')->where('state', 'came_back')->update(['state' => 'cancelled']);
            DB::table('seller_order_steps')->whereIn('action', ['delivered', 'came_back', 'paid', 'buyer_got'])->delete();
            DB::statement('ALTER TABLE seller_orders DROP CONSTRAINT IF EXISTS seller_orders_state_check');
            DB::statement('ALTER TABLE seller_orders ADD CONSTRAINT seller_orders_state_check CHECK (state IN ('.self::OLD_STATES.'))');
            DB::statement('ALTER TABLE seller_orders DROP CONSTRAINT IF EXISTS seller_orders_payment_check');
            DB::statement('ALTER TABLE seller_order_lines DROP CONSTRAINT IF EXISTS seller_order_lines_return_rule_check');
        }

        Schema::table('seller_order_lines', fn (Blueprint $table) => $table->dropColumn('return_rule'));
        Schema::table('seller_orders', function (Blueprint $table) {
            foreach (['shop_order_id', 'delivery_voucher_id', 'payment_voucher_id'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropIndex(['state', 'answer_by']);
            $table->dropIndex(['state', 'deliver_by']);
            $table->dropColumn(['payment_state', 'paid_at', 'delivered_at', 'buyer_got_at', 'answer_by', 'deliver_by', 'late_told_at', 'overdue_at']);
        });
    }
};
