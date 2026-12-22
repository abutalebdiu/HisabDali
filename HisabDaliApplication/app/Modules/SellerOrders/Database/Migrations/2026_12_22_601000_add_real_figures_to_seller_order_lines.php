<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M17.08, M18.02, M18.10 What really changed hands (batch 14). A line keeps
 * what was ordered; qty, rate and amount are now the real ones: the weight
 * packed, or what the buyer took at the door (0 = did not take it). The
 * commission percent is the one in force when the order was placed. Of goods
 * that came back it is kept whether the buyer was the reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_order_lines', function (Blueprint $table) {
            $table->decimal('ordered_qty', 14, 3)->nullable();
            $table->bigInteger('ordered_rate_paisa')->nullable();
            // Hundredths of a percent: 250 = 2.5%.
            $table->unsignedInteger('commission_bp')->default(0);
        });

        DB::table('seller_order_lines')->update(['ordered_qty' => DB::raw('qty'), 'ordered_rate_paisa' => DB::raw('rate_paisa')]);

        Schema::table('seller_orders', function (Blueprint $table) {
            // buyer = did not take it, away = not there or no answer, seller = our own or the carrier's fault.
            $table->string('came_back_kind', 10)->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE seller_order_lines ALTER COLUMN ordered_qty SET NOT NULL');
            DB::statement('ALTER TABLE seller_order_lines ALTER COLUMN ordered_rate_paisa SET NOT NULL');
            DB::statement('ALTER TABLE seller_order_lines DROP CONSTRAINT IF EXISTS seller_order_lines_figures_check');
            DB::statement('ALTER TABLE seller_order_lines ADD CONSTRAINT seller_order_lines_figures_check CHECK (qty >= 0 AND qty_base >= 0 AND ordered_qty > 0 AND rate_paisa >= 0 AND amount_paisa >= 0 AND commission_bp <= 10000)');
            DB::statement("ALTER TABLE seller_orders ADD CONSTRAINT seller_orders_came_back_check CHECK (came_back_kind IS NULL OR came_back_kind IN ('buyer', 'away', 'seller'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE seller_orders DROP CONSTRAINT IF EXISTS seller_orders_came_back_check');
            DB::statement('ALTER TABLE seller_order_lines DROP CONSTRAINT IF EXISTS seller_order_lines_figures_check');
            // The old check knows no line of nothing: those keep the ordered figures, with no money.
            DB::table('seller_order_lines')->where('qty', 0)->update(['qty' => DB::raw('ordered_qty'), 'qty_base' => DB::raw('greatest(round(ordered_qty * factor, 3), 0.001)'), 'amount_paisa' => 0]);
            DB::statement('ALTER TABLE seller_order_lines ADD CONSTRAINT seller_order_lines_figures_check CHECK (qty > 0 AND qty_base > 0 AND rate_paisa >= 0 AND amount_paisa >= 0)');
            DB::table('seller_order_steps')->where('action', 'changed')->delete();
        }

        Schema::table('seller_orders', fn (Blueprint $table) => $table->dropColumn('came_back_kind'));
        Schema::table('seller_order_lines', fn (Blueprint $table) => $table->dropColumn(['ordered_qty', 'ordered_rate_paisa', 'commission_bp']));
    }
};
