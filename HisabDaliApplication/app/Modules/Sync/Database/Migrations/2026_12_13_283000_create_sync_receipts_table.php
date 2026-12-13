<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M25.03 Op results kept for replay (SRS R1 Part 1 "sync_op_results",
 * FR-M25.03-01, -02, -11). Added by hand. One row per change a phone sent,
 * keyed by (business_id, client_uuid) — the change's own UUID, which for a
 * create is also the new record's client_uuid (sync contract). Written by
 * App\Modules\Sync\Support\Idempotency; kept receipt_days (30) days.
 *
 *  - result: the answer exactly as first returned (SyncInbox shape);
 *  - is_final: only final answers are replayed (applied, conflict, and
 *    rejected for a field or rule error). Held codes (MODULE_DISABLED …)
 *    and SERVER_ERROR are kept for support but the same change is processed
 *    again when it comes back (FR-M25.03-11);
 *  - payload_hash: SHA-256 of the normalized data (ClientId::hash), for
 *    support only — a resent op with a changed payload still gets the
 *    stored answer (AC-M25.03-02);
 *  - merged_fields / conflict / noop: the M25.04 additions (FR-M25.04-19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_uuid');
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('device_uuid')->nullable();
            $table->string('entity', 40);
            $table->string('op', 10);
            $table->string('status', 12);
            $table->string('error_code', 40)->nullable();
            $table->string('record_id', 64)->nullable();
            $table->unsignedInteger('version')->nullable();
            $table->jsonb('flags')->default('[]');
            $table->jsonb('merged_fields')->nullable();
            $table->jsonb('conflict')->nullable();
            $table->boolean('noop')->default(false);
            $table->boolean('is_final')->default(true);
            $table->char('payload_hash', 64)->nullable();
            $table->jsonb('result');
            $table->timestamp('client_time')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'client_uuid']);
            $table->index(['business_id', 'status', 'created_at']);
            $table->index(['created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE sync_receipts ADD CONSTRAINT sync_receipts_status_check CHECK (status IN ('applied', 'duplicate', 'conflict', 'rejected'))");
            DB::statement("ALTER TABLE sync_receipts ADD CONSTRAINT sync_receipts_op_check CHECK (op IN ('create', 'update', 'delete'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_receipts');
    }
};
