<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M30.02 Animals, birds, fish and what they give, bought, sold, eaten at
 * home or given away: one row and its lines. The money is in the voucher, how
 * many are alive in livestock_records (Heads); the sums here are what was
 * written, never a balance. Written only by
 * App\Modules\LivestockBooks\Support\Trades. Added by hand (batch 25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('livestock_trades', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The same form sent twice is one trade.
            $table->uuid('form_key');
            // buy, sale, home, give.
            $table->string('kind', 5);
            $table->date('done_on');
            // Empty: milk or eggs of several together, on nobody's name.
            $table->foreignUuid('livestock_unit_id')->nullable()->constrained('livestock_units');
            $table->foreignUuid('livestock_batch_id')->nullable()->constrained('livestock_batches');
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->bigInteger('total_paisa')->default(0);
            // Kept back by the arat, and carriage paid by oneself.
            $table->bigInteger('commission_paisa')->default(0);
            $table->bigInteger('transport_paisa')->default(0);
            // Sold while days after a medicine were not over: until when they ran and why it was sold all the same.
            $table->date('wait_until')->nullable();
            $table->string('wait_reason', 200)->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->string('undo_reason', 300)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'done_on']);
            $table->index(['livestock_unit_id', 'done_on']);
            $table->index(['livestock_batch_id', 'done_on']);
        });

        Schema::create('livestock_trade_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_trade_id')->constrained('livestock_trades')->cascadeOnDelete();
            $table->smallInteger('line_no');
            // heads (animals, birds, fish), milk, eggs, dung, wool, other.
            $table->string('what', 6);
            // The kind of fish, or the words for "other".
            $table->string('name', 80)->nullable();
            $table->foreignUuid('livestock_batch_kind_id')->nullable()->constrained('livestock_batch_kinds')->nullOnDelete();
            $table->unsignedInteger('heads')->nullable();
            // Kilos of animals, birds and fish; litres, pieces or kilos of what they give.
            $table->decimal('qty', 12, 3)->nullable();
            $table->string('unit', 10)->nullable();
            $table->bigInteger('amount_paisa')->default(0);
            // The row of livestock_records that took the heads out or put them in.
            $table->uuid('livestock_record_id')->nullable();
            $table->timestamps();

            $table->unique(['livestock_trade_id', 'line_no']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE livestock_trades ADD CONSTRAINT livestock_trades_check CHECK (kind IN ('buy', 'sale', 'home', 'give') AND total_paisa >= 0 AND commission_paisa >= 0 AND transport_paisa >= 0 AND (livestock_batch_id IS NULL OR livestock_unit_id IS NOT NULL))");
            DB::statement("ALTER TABLE livestock_trade_lines ADD CONSTRAINT livestock_trade_lines_check CHECK (what IN ('heads', 'milk', 'eggs', 'dung', 'wool', 'other') AND amount_paisa >= 0 AND (qty IS NULL OR qty > 0))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('livestock_trade_lines');
        Schema::dropIfExists('livestock_trades');
    }
};
