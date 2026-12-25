<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M54.03 to M54.06 The money of a mess. Sums stand in the books only:
 * mess_costs says who did the shopping for a cost, mess_months which month
 * was finished with what figures, mess_messages who was sent his account by
 * SMS, so that nobody gets it twice. Added by hand (batch 33).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mess_costs', function (Blueprint $table) {
            $table->foreignUuid('voucher_id')->primary()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Who went to the market, or from whose pocket it was paid.
            $table->foreignUuid('member_id')->nullable()->constrained('mess_members')->restrictOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'member_id']);
        });

        Schema::create('mess_months', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // "2026-12"
            $table->char('month', 7);
            $table->string('state', 10)->default('closed');
            // What the month was closed with (MonthBook::of); the page of a closed month reads this and not the books.
            $table->jsonb('figures');
            $table->jsonb('voucher_ids');
            $table->timestamp('closed_at');
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at')->nullable();
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            // One of the reasons of mess_months.why.
            $table->string('open_why', 20)->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'month']);
        });

        Schema::create('mess_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('member_id')->constrained('mess_members')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->char('month', 7);
            $table->string('state', 10)->default('sending');
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id', 'month']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE mess_months ADD CONSTRAINT mess_months_state_check CHECK (state IN ('closed', 'open'))");
            DB::statement("ALTER TABLE mess_messages ADD CONSTRAINT mess_messages_state_check CHECK (state IN ('sending', 'sent', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mess_messages');
        Schema::dropIfExists('mess_months');
        Schema::dropIfExists('mess_costs');
    }
};
