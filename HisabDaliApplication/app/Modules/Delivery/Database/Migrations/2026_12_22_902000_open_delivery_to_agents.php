<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M19.06 A delivery agent may carry an order: a new kind of carrier, and which goods go with one. A kind of goods starts as "somebody else" is set. Added by hand (batch 17). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('delivery_classes', 'agent')) {
            Schema::table('delivery_classes', fn (Blueprint $table) => $table->string('agent', 20)->default('yes'));
        }

        DB::table('delivery_classes')->update(['agent' => DB::raw('other')]);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE delivery_classes ADD CONSTRAINT delivery_classes_agent_check CHECK (agent IN ('yes', 'near', 'no'))");
            DB::statement('ALTER TABLE seller_orders DROP CONSTRAINT IF EXISTS seller_orders_carrier_check');
            DB::statement("ALTER TABLE seller_orders ADD CONSTRAINT seller_orders_carrier_check CHECK (carrier_kind IS NULL OR carrier_kind IN ('own', 'courier', 'other', 'agent'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // Orders an agent carried are "somebody else" for the older code.
            DB::table('seller_orders')->where('carrier_kind', 'agent')->update(['carrier_kind' => 'other']);
            DB::statement('ALTER TABLE seller_orders DROP CONSTRAINT IF EXISTS seller_orders_carrier_check');
            DB::statement("ALTER TABLE seller_orders ADD CONSTRAINT seller_orders_carrier_check CHECK (carrier_kind IS NULL OR carrier_kind IN ('own', 'courier', 'other'))");
        }

        Schema::table('delivery_classes', fn (Blueprint $table) => $table->dropColumn('agent'));
    }
};
