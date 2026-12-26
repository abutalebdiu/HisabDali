<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M58.05 The bill of a milk customer for some days. The money is one sale of
 * livestock_trades with its voucher; whether the bill stands is read there
 * (undone_at), what is paid out of the ledger. Which milk is on it:
 * milk_deliveries.milk_bill_id. Written only by
 * App\Modules\MilkBills\Support\MilkBills. Added by hand (batch 36).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('milk_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('milk_customer_id')->constrained('milk_customers')->cascadeOnDelete();
            $table->foreignUuid('livestock_trade_id')->unique()->constrained('livestock_trades')->cascadeOnDelete();
            // The same form sent twice is one bill of each customer.
            $table->uuid('form_key');
            // The first and the last day with milk on this bill.
            $table->date('from_on');
            $table->date('to_on');
            $table->decimal('litres', 10, 2);
            // What the milk came to, what was let off, and the bill.
            $table->bigInteger('gross_paisa');
            $table->bigInteger('less_paisa')->default(0);
            $table->string('less_note', 100)->nullable();
            $table->bigInteger('total_paisa');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'to_on']);
            $table->index(['milk_customer_id', 'to_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE milk_bills ADD CONSTRAINT milk_bills_check CHECK (to_on >= from_on AND litres > 0 AND less_paisa >= 0 AND total_paisa > 0 AND total_paisa = gross_paisa - less_paisa)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('milk_bills');
    }
};
