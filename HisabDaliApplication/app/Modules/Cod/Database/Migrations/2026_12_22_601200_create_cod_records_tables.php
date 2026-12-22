<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M18.01 Who has the money of an order paid at the door: the buyer until the
 * goods are given, then the one who carried them, then the seller. One row
 * per order and one move per change of hands; the platform never holds it.
 * Added by hand (batch 14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cod_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->unique()->constrained('seller_orders')->cascadeOnDelete();
            // waiting = with the buyer, goods on the way; carried = the carrier took it; owed = the buyer pays later; received; nothing = goods came back.
            $table->string('state', 10);
            $table->string('carrier_kind', 10)->nullable();
            $table->string('holder_name', 100)->nullable();
            $table->string('holder_mobile', 20)->nullable();
            $table->bigInteger('amount_paisa');
            $table->bigInteger('received_paisa')->default(0);
            // Since when it is where it is now.
            $table->timestamp('since');
            $table->timestamps();

            $table->index(['business_id', 'state', 'since']);
        });

        Schema::create('cod_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('cod_record_id')->constrained('cod_records')->cascadeOnDelete();
            $table->string('from_state', 10)->nullable();
            $table->string('to_state', 10);
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['cod_record_id', 'created_at']);
        });

        // M18.10: what a number did with its earlier orders.
        Schema::table('seller_orders', fn (Blueprint $table) => $table->index(['buyer_mobile', 'closed_at']));

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE cod_records ADD CONSTRAINT cod_records_state_check CHECK (state IN ('waiting', 'carried', 'owed', 'received', 'nothing'))");
            // Orders of before: on the way, or delivered and not paid.
            DB::statement("INSERT INTO cod_records (id, business_id, seller_order_id, state, carrier_kind, holder_name, holder_mobile, amount_paisa, received_paisa, since, created_at, updated_at)
                SELECT gen_random_uuid(), business_id, id, CASE WHEN state = 'handed_over' THEN 'waiting' ELSE 'carried' END, carrier_kind, carrier_name, carrier_mobile, total_paisa, 0, coalesce(delivered_at, left_at, now()), now(), now()
                FROM seller_orders WHERE state = 'handed_over' OR (state = 'delivered' AND payment_state = 'due')");
        }
    }

    public function down(): void
    {
        Schema::table('seller_orders', fn (Blueprint $table) => $table->dropIndex(['buyer_mobile', 'closed_at']));
        Schema::dropIfExists('cod_moves');
        Schema::dropIfExists('cod_records');
    }
};
