<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M25.04 / M25.02 Server copies of the changes that need a person. Added by
 * hand (the generated sync_conflicts migration had only entity, kind, status,
 * reason). The SRS keeps sync_conflicts on the phone; the server keeps this
 * copy so the owner and the web panel can see and settle them (page
 * panel.sync_conflicts.*), and so the 72-hour reminder (NTF-16) can run.
 *
 * sync_conflicts — one row per change answered VERSION_CONFLICT, NOT_FOUND
 * for a known record, or INVALID_TRANSITION for a record now closed:
 *  - kind: fields | deleted | closed (FR-M25.04-07);
 *  - server_record: the record as it was ("theirs"); incoming: the change
 *    ("mine": data, base_values, base_version); conflicts: per field
 *    base / mine / theirs / changed_by / changed_at (mobile numbers by their
 *    last 4 digits only); clean_fields; reason merged_invalid when set;
 *  - status: open → resolved (kept current or own values) | discarded.
 *
 * sync_failures — changes the server could not take because of its own fault
 * (SERVER_ERROR): one row per change, counted; "stuck" at stuck_after (5)
 * (BR-M25.02-03); support code = first 8 characters of the change's UUID and
 * the last trace id (FR-M25.02-05).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_conflicts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_uuid');
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('device_uuid')->nullable();
            $table->string('entity', 40);
            $table->string('op', 10)->default('update');
            $table->string('record_id', 64)->nullable();
            $table->string('kind', 10)->default('fields');
            $table->string('status', 10)->default('open');
            $table->string('reason', 60)->nullable();
            $table->unsignedInteger('base_version')->nullable();
            $table->unsignedInteger('server_version')->nullable();
            $table->jsonb('server_record')->default('{}');
            $table->jsonb('incoming')->default('{}');
            $table->jsonb('conflicts')->default('[]');
            $table->jsonb('clean_fields')->default('[]');
            $table->jsonb('choices')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'client_uuid']);
            $table->index(['business_id', 'status', 'created_at']);
            $table->index(['business_id', 'user_id', 'status']);
        });

        Schema::create('sync_failures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_uuid');
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('device_uuid')->nullable();
            $table->string('entity', 40);
            $table->string('op', 10);
            $table->string('error_code', 40)->default('SERVER_ERROR');
            $table->string('error_class', 120)->nullable();
            $table->string('trace_id', 40);
            $table->unsignedInteger('attempts')->default(1);
            $table->boolean('stuck')->default(false);
            $table->string('status', 10)->default('open');
            $table->timestamp('first_failed_at');
            $table->timestamp('last_failed_at');
            $table->foreignUuid('seen_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'client_uuid']);
            $table->index(['business_id', 'status', 'last_failed_at']);
            $table->index(['trace_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE sync_conflicts ADD CONSTRAINT sync_conflicts_kind_check CHECK (kind IN ('fields', 'deleted', 'closed'))");
            DB::statement("ALTER TABLE sync_conflicts ADD CONSTRAINT sync_conflicts_status_check CHECK (status IN ('open', 'resolved', 'discarded'))");
            DB::statement("ALTER TABLE sync_failures ADD CONSTRAINT sync_failures_status_check CHECK (status IN ('open', 'applied', 'seen'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_failures');
        Schema::dropIfExists('sync_conflicts');
    }
};
