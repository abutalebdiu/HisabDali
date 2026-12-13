<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M25.05 FR-M25.05-06 tombstones: one row per synced record that was
 * deleted for good, so the next pull tells phones to remove it. Written by
 * App\Modules\Sync\Support\Tombstones from the model's "deleted" event (in
 * the delete's own transaction); kept sync.tombstone_days, then pruned.
 * Soft-deleted records (operations) need no row: the pull sends them as
 * deletes from deleted_at. Added by hand (batch 8, Agent C).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_tombstones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('entity', 40);
            $table->string('record_id', 64);
            $table->string('module_key', 40)->nullable();
            $table->timestamp('deleted_at', 6);
            $table->timestamp('created_at')->nullable();

            $table->index(['business_id', 'entity', 'deleted_at', 'id']);
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_tombstones');
    }
};
