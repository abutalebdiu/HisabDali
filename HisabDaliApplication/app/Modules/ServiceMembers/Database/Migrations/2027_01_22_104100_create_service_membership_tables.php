<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M81.16 A membership of HisabDali's services, bought by a person for
 * themselves or for an office, and how it was paid.
 *
 * service_memberships: price, months and what a member gets are copied, so a
 * later change never touches one that was sold. open → paid | cancelled. It
 * runs from starts_on to ends_on, or to ended_on when an admin ended it and
 * gives money back (back_*). It stays as a paper of money.
 *
 * service_membership_payments: like ad_order_payments (M80.11): sent by hand
 * and compared by an admin, or told by a payment company (M32.05).
 *
 * service_providers.member_bp: the discount a provider gives members by its
 * own will, in hundredths of a percent. Added by hand (batch 48).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // SM-26-000001, one series.
            $table->string('number', 20)->unique();
            // Who bought it. With an office, the membership is that office's (M81.16; the table service_offices comes later).
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('service_office_id')->nullable();
            $table->unsignedBigInteger('total_paisa');
            $table->smallInteger('months');
            // What it gives, as it was sold: no fee of HisabDali; the discount of those providers who give one.
            $table->boolean('no_fee');
            $table->boolean('provider_off');
            $table->string('state', 10)->default('open');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            // owner, expired.
            $table->string('cancel_reason', 10)->nullable();
            // Days in Bangladesh, both are part of it.
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            // The last day after an admin ended it; the day before starts_on when it never ran.
            $table->date('ended_on')->nullable();
            $table->timestamp('told_end_at')->nullable();
            // due: an admin gives it back by hand; done.
            $table->string('back_state', 10)->nullable();
            $table->smallInteger('back_months')->nullable();
            $table->unsignedBigInteger('back_paisa')->nullable();
            $table->string('back_why', 200)->nullable();
            $table->timestamp('back_at')->nullable();
            // The number of the transfer.
            $table->string('back_note', 200)->nullable();
            $table->foreignUuid('back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('back_done_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('service_office_id');
            $table->index(['state', 'created_at']);
            $table->index(['state', 'ends_on']);
            $table->index('back_state');
        });

        Schema::create('service_membership_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('membership_id')->constrained('service_memberships')->restrictOnDelete();
            $table->string('method', 10);
            // Encrypted; empty when a payment company told us.
            $table->text('sender_account')->nullable();
            $table->string('sender_last4', 4)->nullable();
            $table->string('txn_id', 100);
            $table->string('txn_id_claimed', 100)->nullable();
            $table->date('paid_on');
            $table->string('status', 10)->default('pending');
            $table->unsignedBigInteger('received_paisa')->nullable();
            $table->string('note', 200)->nullable();
            $table->string('reject_reason', 200)->nullable();
            $table->foreignUuid('online_payment_id')->nullable()->unique()->constrained('online_payments')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['method', 'txn_id']);
            $table->index(['status', 'created_at']);
            $table->index('membership_id');
        });

        Schema::table('service_providers', fn (Blueprint $table) => $table->integer('member_bp')->nullable());

        if (DB::getDriverName() === 'pgsql') {
            // "service_member" is longer than the 12 letters this column had; it stays wide on the way back.
            DB::statement('ALTER TABLE online_payments ALTER COLUMN purpose TYPE varchar(20)');
            DB::statement("ALTER TABLE service_memberships ADD CONSTRAINT service_memberships_check CHECK (total_paisa > 0 AND months BETWEEN 1 AND 36 AND (no_fee OR provider_off) AND state IN ('open', 'paid', 'cancelled') AND (state = 'paid') = (paid_at IS NOT NULL) AND (state = 'cancelled') = (cancelled_at IS NOT NULL) AND (state = 'paid') = (starts_on IS NOT NULL AND ends_on IS NOT NULL) AND (ends_on IS NULL OR ends_on >= starts_on))");
            DB::statement("ALTER TABLE service_memberships ADD CONSTRAINT service_memberships_back_check CHECK ((back_state IS NULL AND ended_on IS NULL) OR (back_state IN ('due', 'done') AND state = 'paid' AND ended_on IS NOT NULL AND back_paisa > 0 AND back_paisa <= total_paisa AND back_months BETWEEN 1 AND months AND back_at IS NOT NULL))");
            // One that is not paid yet, of a person or an office, whoever presses first.
            DB::statement("CREATE UNIQUE INDEX service_memberships_one_open ON service_memberships (coalesce(service_office_id, user_id)) WHERE state = 'open'");
            DB::statement("ALTER TABLE service_membership_payments ADD CONSTRAINT service_membership_payments_check CHECK (status IN ('pending', 'approved', 'rejected') AND method IN ('bkash', 'nagad', 'bank', 'card', 'test') AND (sender_last4 IS NOT NULL OR online_payment_id IS NOT NULL OR decided_at IS NOT NULL))");
            DB::statement("CREATE UNIQUE INDEX service_membership_payments_one_waiting ON service_membership_payments (membership_id) WHERE status = 'pending'");
            DB::statement('ALTER TABLE service_providers ADD CONSTRAINT service_providers_member_check CHECK (member_bp IS NULL OR member_bp BETWEEN 1 AND 10000)');
        }
    }

    public function down(): void
    {
        DB::getDriverName() === 'pgsql' && DB::statement('ALTER TABLE service_providers DROP CONSTRAINT IF EXISTS service_providers_member_check');
        Schema::table('service_providers', fn (Blueprint $table) => $table->dropColumn('member_bp'));
        Schema::dropIfExists('service_membership_payments');
        Schema::dropIfExists('service_memberships');
    }
};
