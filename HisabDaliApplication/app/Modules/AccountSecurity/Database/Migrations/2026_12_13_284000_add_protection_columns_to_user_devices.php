<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M25.06 Device protection, lock and wipe (SRS R1 Part 3a M25.06; Part 1 §5.3
 * user_devices). Added by hand: the columns M01.05 left for MS2.
 *
 *  - wipe_business_ids: businesses whose local data the phone must delete at
 *    its next contact (member removed, owner cut the phone off, business
 *    closed). SRS type uuid[]; kept as a jsonb list of uuid strings so the
 *    Eloquent "array" cast reads it (stand-in, same meaning).
 *  - wipe_requested_at / _by / _by_type: a whole-phone wipe asked by the
 *    person or a support admin. The device is also signed out (revoked_at),
 *    so the phone gets DEVICE_REVOKED and deletes every database, key, file
 *    and PIN of that user (FR-M25.06-06).
 *  - revoked_seen_at: the first time a signed-out phone called after the
 *    sign-out ("the response time is logged", M25.06 wipe table).
 *  - wiped_at: the phone reported the whole wipe as done.
 *  - lock_requested_at / _by / _by_type / lock_reason: a remote lock (addition,
 *    not in the SRS table): the app goes to "password_required" and keeps its
 *    data; it opens again once the person (or support) lifts the lock.
 *  - integrity_verdict / integrity_checked_at: rooted phone or emulator,
 *    a warning only (FR-M25.06-10).
 *  - last_check_at: last device check call.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_devices', function (Blueprint $table) {
            $table->jsonb('wipe_business_ids')->default('[]');
            $table->timestamp('wipe_requested_at')->nullable();
            $table->uuid('wipe_requested_by')->nullable();
            $table->string('wipe_requested_by_type', 10)->nullable();
            $table->timestamp('revoked_seen_at')->nullable();
            $table->timestamp('wiped_at')->nullable();
            $table->timestamp('lock_requested_at')->nullable();
            $table->uuid('lock_requested_by')->nullable();
            $table->string('lock_requested_by_type', 10)->nullable();
            $table->string('lock_reason', 200)->nullable();
            $table->string('integrity_verdict', 20)->nullable();
            $table->timestamp('integrity_checked_at')->nullable();
            $table->timestamp('last_check_at')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE user_devices ADD CONSTRAINT user_devices_wipe_ids_check CHECK (jsonb_typeof(wipe_business_ids) = 'array')");
            DB::statement("ALTER TABLE user_devices ADD CONSTRAINT user_devices_integrity_check CHECK (integrity_verdict IS NULL OR integrity_verdict IN ('ok', 'rooted', 'emulator', 'unknown'))");
            DB::statement("ALTER TABLE user_devices ADD CONSTRAINT user_devices_wipe_by_check CHECK (wipe_requested_by_type IS NULL OR wipe_requested_by_type IN ('user', 'admin'))");
            DB::statement("ALTER TABLE user_devices ADD CONSTRAINT user_devices_lock_by_check CHECK (lock_requested_by_type IS NULL OR lock_requested_by_type IN ('user', 'admin'))");
            DB::statement("CREATE INDEX user_devices_wipe_pending_idx ON user_devices (user_id) WHERE wipe_business_ids <> '[]'::jsonb");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS user_devices_wipe_pending_idx');
            foreach (['wipe_ids', 'integrity', 'wipe_by', 'lock_by'] as $name) {
                DB::statement("ALTER TABLE user_devices DROP CONSTRAINT IF EXISTS user_devices_{$name}_check");
            }
        }

        Schema::table('user_devices', function (Blueprint $table) {
            $table->dropColumn([
                'wipe_business_ids', 'wipe_requested_at', 'wipe_requested_by', 'wipe_requested_by_type',
                'revoked_seen_at', 'wiped_at', 'lock_requested_at', 'lock_requested_by', 'lock_requested_by_type',
                'lock_reason', 'integrity_verdict', 'integrity_checked_at', 'last_check_at',
            ]);
        });
    }
};
