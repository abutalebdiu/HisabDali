<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M45.02 What the voucher of a site's cost cannot hold: which machine or
 * vehicle worked, how long, at what rate. The cost itself is an ordinary
 * expense voucher. A row without a voucher is a day of the business's own
 * machine: it costs nothing here. Added by hand (batch 28).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('con_cost_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('con_projects')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->date('day');
            // The machine in words, and the business's own one (M33) if it was that.
            $table->string('machine', 120)->nullable();
            $table->foreignUuid('asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->decimal('qty', 10, 2)->nullable();
            // hour, day, trip, month.
            $table->string('per', 10)->nullable();
            $table->unsignedBigInteger('rate_paisa')->nullable();
            $table->string('note', 200)->nullable();
            // Only for a row without a voucher: a voucher says itself that it was reversed.
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 250)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['project_id', 'day']);
            $table->index('asset_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE con_cost_rows ADD CONSTRAINT con_cost_rows_per CHECK (per IS NULL OR per IN ('hour', 'day', 'trip', 'month'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('con_cost_rows');
    }
};
