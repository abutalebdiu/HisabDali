<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M18.03 An order to be paid online waits as "unpaid" until pay_by; M19.08
 * the extra for heavy goods, a part of the delivery charge, and the seller's
 * choice not to take it. Added by hand (batch 15).
 */
return new class extends Migration
{
    private const OLD_STATES = "'new', 'accepted', 'packed', 'handed_over', 'delivered', 'picked_up', 'came_back', 'refused', 'cancelled'";

    public function up(): void
    {
        Schema::table('seller_orders', function (Blueprint $table) {
            $table->bigInteger('heavy_paisa')->default(0);
            $table->timestamp('pay_by')->nullable();
            $table->index(['state', 'pay_by']);
        });

        Schema::table('seller_delivery_rules', function (Blueprint $table) {
            $table->boolean('no_heavy')->default(false);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE seller_orders DROP CONSTRAINT IF EXISTS seller_orders_state_check');
            DB::statement("ALTER TABLE seller_orders ADD CONSTRAINT seller_orders_state_check CHECK (state IN ('unpaid', ".self::OLD_STATES.'))');
            DB::statement("ALTER TABLE seller_orders ADD CONSTRAINT seller_orders_unpaid_check CHECK (state <> 'unpaid' OR (payment_method <> 'cod' AND pay_by IS NOT NULL AND paid_at IS NULL))");
            DB::statement('ALTER TABLE seller_orders ADD CONSTRAINT seller_orders_heavy_check CHECK (heavy_paisa >= 0 AND heavy_paisa <= delivery_paisa)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE seller_orders DROP CONSTRAINT IF EXISTS seller_orders_unpaid_check');
            DB::statement('ALTER TABLE seller_orders DROP CONSTRAINT IF EXISTS seller_orders_heavy_check');
            // An order never paid is a cancelled one in the words the old check knows.
            DB::table('seller_orders')->where('state', 'unpaid')->update(['state' => 'cancelled', 'closed_at' => now(), 'closed_by' => 'system']);
            DB::statement('ALTER TABLE seller_orders DROP CONSTRAINT IF EXISTS seller_orders_state_check');
            DB::statement('ALTER TABLE seller_orders ADD CONSTRAINT seller_orders_state_check CHECK (state IN ('.self::OLD_STATES.'))');
        }

        Schema::table('seller_orders', function (Blueprint $table) {
            $table->dropIndex(['state', 'pay_by']);
            $table->dropColumn(['heavy_paisa', 'pay_by']);
        });

        Schema::table('seller_delivery_rules', function (Blueprint $table) {
            $table->dropColumn('no_heavy');
        });
    }
};
