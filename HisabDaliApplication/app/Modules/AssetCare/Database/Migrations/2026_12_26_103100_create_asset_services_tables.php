<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M33.03 The services of an asset (oil change every 2 months or 3,000 km)
 * and each time one was done. The date part of a plan is a schedule of type
 * asset_service (M41.03). next_on and next_total are worked out again after
 * every change; cost_paisa is what the expense voucher says. Written only by
 * App\Modules\AssetCare\Support\AssetServices. Added by hand (batch 21).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_services', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            $table->string('name', 100);
            // Every so many days, weeks or months, and/or every so many km or hours: whatever comes first.
            $table->smallInteger('every_n')->nullable();
            $table->string('every_unit', 5)->nullable();
            $table->decimal('every_run', 12, 1)->nullable();
            $table->string('run_kind', 5)->nullable();
            // Counted from here until the first one is written down.
            $table->date('start_on');
            $table->decimal('start_value', 12, 1)->nullable();
            $table->decimal('start_total', 14, 1)->nullable();
            $table->date('last_on')->nullable();
            $table->decimal('last_total', 14, 1)->nullable();
            $table->date('next_on')->nullable();
            $table->decimal('next_total', 14, 1)->nullable();
            // The km or hours people were told about (once).
            $table->decimal('told_total', 14, 1)->nullable();
            $table->smallInteger('remind_days')->default(0);
            $table->decimal('remind_run', 12, 1)->nullable();
            $table->bigInteger('expected_paisa')->nullable();
            // The workshop or mechanic.
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->string('state', 10)->default('active');
            $table->timestamp('stopped_at')->nullable();
            $table->string('stop_reason', 200)->nullable();
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'state']);
            $table->index('asset_id');
        });

        Schema::create('asset_service_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_service_id')->constrained('asset_services');
            $table->foreignUuid('asset_id')->constrained('assets');
            // The same form sent twice is one service.
            $table->uuid('form_key');
            $table->date('done_on');
            // The day it was planned for, when it had one.
            $table->date('due_on')->nullable();
            $table->string('run_kind', 5)->nullable();
            $table->decimal('value', 12, 1)->nullable();
            $table->decimal('total', 14, 1)->nullable();
            $table->foreignUuid('asset_reading_id')->nullable()->constrained('asset_readings')->nullOnDelete();
            $table->string('work', 500)->nullable();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->bigInteger('cost_paisa')->nullable();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->string('undo_reason', 250)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['asset_id', 'done_on']);
            $table->index(['asset_service_id', 'done_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE asset_services ADD CONSTRAINT asset_services_every_check CHECK ((every_n IS NULL) = (every_unit IS NULL) AND (every_run IS NULL) = (run_kind IS NULL) AND (every_n IS NOT NULL OR every_run IS NOT NULL) AND (every_n IS NULL OR every_n > 0) AND (every_run IS NULL OR every_run > 0))");
            DB::statement("ALTER TABLE asset_services ADD CONSTRAINT asset_services_state_check CHECK (state IN ('active', 'stopped') AND (every_unit IS NULL OR every_unit IN ('day', 'week', 'month')) AND (run_kind IS NULL OR run_kind IN ('km', 'hour')))");
            // Two people who write the same service of the same day.
            DB::statement('CREATE UNIQUE INDEX asset_service_logs_one_a_day ON asset_service_logs (asset_service_id, done_on) WHERE undone_at IS NULL');
        }
    }

    public function down(): void
    {
        // Their dates belong to nobody without the plans.
        DB::table('schedule_occurrences')->whereIn('schedule_id', DB::table('schedules')->where('schedule_type', 'asset_service')->select('id'))->delete();
        Schema::dropIfExists('asset_service_logs');
        Schema::dropIfExists('asset_services');
        DB::table('schedules')->where('schedule_type', 'asset_service')->delete();
    }
};
