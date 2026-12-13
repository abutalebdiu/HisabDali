<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M01.05 Account deletion requests (SRS Part 1 §5.3 deletion_requests, Part
 * 2a M01.05). Written by hand (no list or form of its own: the person's page
 * /account/delete and the read-only tab on /admin/data-requests).
 *
 * Status: requested → cancelled (by the person, before effective_at) or
 * completed (by the nightly job after effective_at). One open request per
 * person (BR-M01.05-03, partial unique index on PostgreSQL).
 *
 * Added by hand: notice_mobile_enc, the number to send the completion SMS to
 * (NTF-07 goes "to the number held in the encrypted job", FR-NTF-09); it is
 * emptied when the request completes or is cancelled.
 *
 * Also adds to users (M01.05 anonymization): mobile may be empty after
 * deletion or a number release, mobile_last4 (kept for the audit trail),
 * deleted_at and anonymized_at; and to businesses: closed_at (an owner's
 * businesses close when the account is deleted, FR-M24.02-12).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deletion_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('channel', 4);
            $table->string('status', 10)->default('requested');
            $table->string('reason', 20)->nullable();
            $table->text('notice_mobile_enc')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('effective_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'effective_at']);
            $table->index('user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('mobile', 20)->nullable()->change();
            $table->char('mobile_last4', 4)->nullable()->after('mobile');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('anonymized_at')->nullable();
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('status');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE deletion_requests ADD CONSTRAINT deletion_requests_channel_check CHECK (channel IN ('app', 'web'))");
            DB::statement("ALTER TABLE deletion_requests ADD CONSTRAINT deletion_requests_status_check CHECK (status IN ('requested', 'cancelled', 'completed'))");
            DB::statement("ALTER TABLE deletion_requests ADD CONSTRAINT deletion_requests_reason_check CHECK (reason IS NULL OR reason IN ('not_useful', 'privacy', 'other_app', 'other'))");
            DB::statement('CREATE UNIQUE INDEX deletion_requests_one_open ON deletion_requests (user_id) WHERE status = \'requested\'');
        }
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('closed_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['mobile_last4', 'deleted_at', 'anonymized_at']);
        });

        Schema::dropIfExists('deletion_requests');
    }
};
