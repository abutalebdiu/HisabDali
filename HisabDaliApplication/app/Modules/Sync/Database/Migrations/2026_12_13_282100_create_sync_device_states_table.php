<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M25.05 / M25.02 where each phone stands with each business: last pull
 * and push, the build it runs, how many changes it still holds (as the
 * phone reports), and the counts of its last push. Read by GET
 * panel/api/sync/status and the owner's staff sync times. The cursor itself
 * lives only on the phone (opaque, FR-M25.05-09). Added by hand (batch 8,
 * Agent C). One row per (business, user, device).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_device_states', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            // The phone's own id (user_devices.device_uuid); "web" for the panel.
            $table->string('device_uuid', 64);
            $table->string('platform', 10)->nullable();
            $table->unsignedInteger('app_build')->nullable();
            $table->timestamp('last_pull_at')->nullable();
            $table->timestamp('last_full_pull_at')->nullable();
            $table->timestamp('last_push_at')->nullable();
            $table->unsignedInteger('pending_ops')->nullable();
            $table->jsonb('last_push_counts')->default('{}');
            $table->jsonb('last_config')->default('{}');
            $table->timestamps();

            $table->unique(['business_id', 'user_id', 'device_uuid']);
            $table->index(['business_id', 'last_pull_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE sync_device_states ADD CONSTRAINT sync_device_states_platform_check CHECK (platform IS NULL OR platform IN ('android', 'ios', 'web'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_device_states');
    }
};
