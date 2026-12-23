<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M37.05 A repair of a vehicle and its lines: labour, parts bought for it,
 * parts taken out of the own stock. The money is in two vouchers (expense,
 * vehicle_parts); the sums here are what the paper says, never a balance.
 * Written only by App\Modules\VehicleCosts\Support\VehicleJobs. Added by
 * hand (batch 24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            // The same form sent twice is one repair.
            $table->uuid('form_key');
            $table->date('done_on');
            // What was wrong or what was done.
            $table->string('title', 150);
            $table->string('note', 500)->nullable();
            // The workshop or mechanic.
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            // What the meter showed (km).
            $table->decimal('value', 12, 1)->nullable();
            // Rows of AssetCare: they are marked there, never deleted. No foreign key, so that its tables can go without these.
            $table->uuid('asset_reading_id')->nullable();
            // The planned service this repair answered.
            $table->uuid('asset_service_log_id')->nullable();
            $table->foreignUuid('expense_voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('parts_voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->string('undo_reason', 250)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'done_on']);
            $table->index(['asset_id', 'done_on']);
        });

        Schema::create('vehicle_job_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('vehicle_job_id')->constrained('vehicle_jobs')->cascadeOnDelete();
            $table->smallInteger('line_no');
            $table->string('kind', 6);
            $table->string('name', 160);
            // The name without spaces, signs and capitals: the same part is found again however it was typed.
            $table->string('name_key', 160);
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignUuid('stock_location_id')->nullable()->constrained('stock_locations')->nullOnDelete();
            $table->decimal('qty', 15, 3)->nullable();
            $table->bigInteger('amount_paisa');
            $table->timestamps();

            $table->unique(['vehicle_job_id', 'line_no']);
            $table->index(['business_id', 'name_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE vehicle_job_lines ADD CONSTRAINT vehicle_job_lines_check CHECK (kind IN ('labour', 'bought', 'stock') AND amount_paisa >= 0 AND (qty IS NULL OR qty > 0))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_job_lines');
        Schema::dropIfExists('vehicle_jobs');
    }
};
