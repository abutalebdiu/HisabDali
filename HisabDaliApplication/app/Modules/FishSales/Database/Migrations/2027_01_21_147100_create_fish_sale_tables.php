<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M85.04 A harvest of one day and where the fish went.
 *
 *  - fish_sales: one paper: sent to an arot (sent, then sold when the slips
 *    are in), sold to a wholesale buyer, by retail, eaten at home, given away.
 *  - fish_sale_rows: what came out of which cycle: kind, size, kilos, pieces.
 *    The fish leave the pond on this day (livestock_record_id).
 *  - fish_sale_slips: the price: the slip of the arotdar, or the sale itself.
 *    Its money is one LivestockTrade for each cycle (fish_sale_trades).
 *  - fish_sale_costs: net, labour, ice, carriage paid by oneself: one expense
 *    for each cycle; whether it stands is read from its voucher.
 *
 * Kilos, pieces and money of a cycle are kept for M85.06. No balance is kept
 * here. Written only by App\Modules\FishSales\Support\FishSales and Slips.
 * Added by hand (batch 47).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fish_sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The same form sent twice is one harvest.
            $table->uuid('form_key');
            $table->unsignedInteger('serial');
            // arot, wholesale, retail, home, given.
            $table->string('kind', 10);
            // sent (the price is not known yet), sold (nothing more is expected).
            $table->string('state', 5);
            $table->date('done_on');
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->unsignedInteger('crates')->nullable();
            // Whose vehicle took it, in words.
            $table->string('carried_by', 120)->nullable();
            // Caught while days after a medicine were not over: until when they ran, and why all the same.
            $table->date('wait_until')->nullable();
            $table->string('wait_reason', 200)->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->string('undo_reason', 300)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->unique(['business_id', 'serial']);
            $table->index(['business_id', 'done_on']);
            $table->index(['business_id', 'state']);
        });

        Schema::create('fish_sale_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fish_sale_id')->constrained('fish_sales')->cascadeOnDelete();
            $table->smallInteger('line_no');
            $table->foreignUuid('livestock_batch_id')->constrained('livestock_batches');
            $table->foreignUuid('livestock_batch_kind_id')->nullable()->constrained('livestock_batch_kinds')->nullOnDelete();
            $table->string('kind_name', 60)->nullable();
            // Big, medium, small: own words.
            $table->string('grade', 40)->nullable();
            $table->decimal('kg', 12, 3);
            $table->unsignedInteger('pieces')->nullable();
            // Worked out from the last sample weight, nobody counted.
            $table->boolean('pieces_estimated')->default(false);
            // The row of livestock_records that took them out of the pond.
            $table->uuid('livestock_record_id')->nullable();
            $table->timestamps();

            $table->unique(['fish_sale_id', 'line_no']);
            $table->index('livestock_batch_id');
        });

        Schema::create('fish_sale_slips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fish_sale_id')->constrained('fish_sales')->cascadeOnDelete();
            $table->uuid('form_key');
            // What stands on the paper of the arotdar.
            $table->string('slip_no', 40)->nullable();
            $table->date('sold_on');
            $table->bigInteger('total_paisa');
            // The percent it was worked out with, when it was.
            $table->decimal('commission_pct', 5, 2)->nullable();
            $table->bigInteger('commission_paisa')->default(0);
            // What else he took off: ice, labour, toll, carriage, other: {"ice": 12000}.
            $table->jsonb('kept')->default('{}');
            $table->bigInteger('kept_paisa')->default(0);
            $table->string('kept_note', 120)->nullable();
            $table->bigInteger('paid_paisa')->default(0);
            // This was the last one: the kilos that are missing are loss of weight on the way.
            $table->boolean('last')->default(true);
            $table->string('note', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->string('undo_reason', 300)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['fish_sale_id', 'sold_on']);
            $table->index(['business_id', 'sold_on']);
        });

        Schema::create('fish_sale_slip_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fish_sale_slip_id')->constrained('fish_sale_slips')->cascadeOnDelete();
            $table->foreignUuid('fish_sale_row_id')->constrained('fish_sale_rows')->cascadeOnDelete();
            $table->decimal('kg', 12, 3);
            // Empty: only the sum was said.
            $table->bigInteger('rate_paisa')->nullable();
            // kg, maund (40 kg), all.
            $table->string('rate_by', 5)->default('kg');
            $table->bigInteger('amount_paisa');
            $table->timestamps();

            $table->unique(['fish_sale_slip_id', 'fish_sale_row_id']);
        });

        Schema::create('fish_sale_trades', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fish_sale_slip_id')->constrained('fish_sale_slips')->cascadeOnDelete();
            $table->foreignUuid('livestock_batch_id')->constrained('livestock_batches');
            $table->foreignUuid('livestock_trade_id')->unique()->constrained('livestock_trades')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['fish_sale_slip_id', 'livestock_batch_id']);
        });

        Schema::create('fish_sale_costs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fish_sale_id')->constrained('fish_sales')->cascadeOnDelete();
            // One press of the form: the parts of the cycles belong together.
            $table->uuid('form_key');
            $table->foreignUuid('livestock_batch_id')->constrained('livestock_batches');
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            // {"net": 5000, "labour": 12000}: the part of this cycle.
            $table->jsonb('parts');
            $table->timestamps();

            $table->unique(['fish_sale_id', 'form_key', 'livestock_batch_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE fish_sales ADD CONSTRAINT fish_sales_check CHECK (kind IN ('arot', 'wholesale', 'retail', 'home', 'given') AND state IN ('sent', 'sold'))");
            DB::statement('ALTER TABLE fish_sale_rows ADD CONSTRAINT fish_sale_rows_check CHECK (kg > 0)');
            DB::statement('ALTER TABLE fish_sale_slips ADD CONSTRAINT fish_sale_slips_check CHECK (total_paisa >= 0 AND commission_paisa >= 0 AND kept_paisa >= 0 AND paid_paisa >= 0 AND commission_paisa + kept_paisa + paid_paisa <= total_paisa)');
            DB::statement("ALTER TABLE fish_sale_slip_rows ADD CONSTRAINT fish_sale_slip_rows_check CHECK (kg >= 0 AND amount_paisa >= 0 AND rate_by IN ('kg', 'maund', 'all'))");
        }
    }

    public function down(): void
    {
        foreach (['fish_sale_costs', 'fish_sale_trades', 'fish_sale_slip_rows', 'fish_sale_slips', 'fish_sale_rows', 'fish_sales'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
