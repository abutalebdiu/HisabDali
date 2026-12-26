<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M57.04 How a sale of a poultry farm was counted and priced: in trays,
 * dozens or kilos, at what rate, and what the buyer took off. For the receipt
 * only: the sale itself, its money and its birds are livestock_trades and the
 * voucher. Written only by App\Modules\PoultrySales\Support\FarmSales. Added
 * by hand (batch 35).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('poultry_sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_trade_id')->unique()->constrained('livestock_trades')->cascadeOnDelete();
            // eggs, birds, litter, bags, other.
            $table->string('what', 6);
            // As he counted them: 12 trays and 7, 20 bags. Of birds the heads and kilos are on the line of the trade.
            $table->decimal('count', 12, 3)->nullable();
            $table->string('count_unit', 8)->nullable();
            $table->unsignedInteger('loose')->nullable();
            // The price and what it is for: tray, dozen, hali, hundred, piece, kg, unit, or all.
            $table->bigInteger('rate_paisa');
            $table->string('price_by', 8);
            // What the buyer took off: kilos not paid for, and money.
            $table->decimal('cut_kg', 10, 3)->nullable();
            $table->bigInteger('cut_paisa')->default(0);
            $table->string('cut_note', 120)->nullable();
            // Eggs of several days: from which day on they were picked up.
            $table->date('shared_from')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'what']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE poultry_sales ADD CONSTRAINT poultry_sales_check CHECK (what IN ('eggs', 'birds', 'litter', 'bags', 'other') AND rate_paisa >= 0 AND cut_paisa >= 0 AND (cut_kg IS NULL OR cut_kg >= 0))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('poultry_sales');
    }
};
