<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M59.04 Where a fattened animal was sold and till when it stays on the farm; one row for each sale of an animal, sales of one form share sale_key. Money is in livestock_trades and the books. Added by hand (batch 36). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fat_sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_trade_id')->unique()->constrained('livestock_trades')->cascadeOnDelete();
            $table->uuid('sale_key');
            $table->smallInteger('line_no');
            $table->string('place', 10);
            $table->string('place_words', 100)->nullable();
            // Sold, but it stays till this day; handed over on that one.
            $table->date('keep_until')->nullable();
            $table->string('keep_words', 200)->nullable();
            $table->date('handed_on')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['sale_key', 'line_no']);
            $table->index(['business_id', 'handed_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE fat_sales ADD CONSTRAINT fat_sales_place_check CHECK (place IN ('haat', 'online', 'farm', 'other'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fat_sales');
    }
};
