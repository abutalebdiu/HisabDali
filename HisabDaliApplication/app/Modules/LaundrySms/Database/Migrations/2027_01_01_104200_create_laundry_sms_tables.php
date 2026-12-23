<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M43.06 Telling customers of a laundry that their clothes are ready or still
 * wait: who said yes to an SMS (asked at the order, kept with day and by
 * whom), and who was told what, once for each order and kind. Who has to be
 * told is worked out from the orders every time. A mobile is never kept
 * here. Written only by App\Modules\LaundrySms\Support. Added by hand
 * (batch 27).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laundry_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->boolean('agreed');
            $table->timestampTz('asked_at');
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });

        Schema::create('laundry_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('order_id')->constrained('laundry_orders')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            // ready; first and second: still not collected
            $table->string('kind', 10);
            // The day in Dhaka on which the customer was told.
            $table->date('day');
            // told (by a person), left (no need), sending, sent, failed
            $table->string('state', 10);
            $table->string('reason', 60)->nullable();
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // The same thing is told once.
            $table->unique(['order_id', 'kind']);
            $table->index(['business_id', 'day']);
            $table->index('party_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE laundry_messages ADD CONSTRAINT laundry_messages_check CHECK (kind IN ('ready', 'first', 'second') AND state IN ('told', 'left', 'sending', 'sent', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laundry_messages');
        Schema::dropIfExists('laundry_consents');
    }
};
