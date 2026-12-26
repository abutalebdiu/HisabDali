<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M62.03 Telling customers of a tailor that their clothes are ready: who said yes to an SMS (asked at the order, kept with day and by
 * whom), and who was told what, once for each order and kind. Who has to be
 * told is worked out from the orders every time. A mobile is never kept
 * here. Written only by App\Modules\TailorSms\Support. Added by hand
 * (batch 37).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tailor_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->boolean('agreed');
            $table->timestampTz('asked_at');
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });

        Schema::create('tailor_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('order_id')->constrained('tailor_orders')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            // ready; fitting: clothes that came back are ready again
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
            DB::statement("ALTER TABLE tailor_messages ADD CONSTRAINT tailor_messages_check CHECK (kind IN ('ready', 'fitting') AND state IN ('told', 'left', 'sending', 'sent', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tailor_messages');
        Schema::dropIfExists('tailor_consents');
    }
};
