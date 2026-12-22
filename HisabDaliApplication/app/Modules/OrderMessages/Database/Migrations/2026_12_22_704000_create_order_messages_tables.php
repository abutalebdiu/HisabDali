<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M22.04 order_sms: every SMS to a buyer about an order, waiting, sent or
 * left out, and who pays it (the buyer's number is not kept here).
 * order_message_stops: what a buyer does not want to hear; a person with an
 * account by event, a visitor for one order. Added by hand (batch 15).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_sms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->constrained('seller_orders')->cascadeOnDelete();
            $table->string('event', 20);
            $table->string('notice', 30);
            $table->string('payer', 10);
            $table->string('status', 10);
            $table->string('reason', 60)->nullable();
            $table->text('body');
            $table->unsignedSmallInteger('segments');
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->string('dedupe_key', 160)->unique();
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_for']);
            $table->index(['payer', 'sent_at']);
            $table->index(['business_id', 'created_at']);
            $table->index('seller_order_id');
        });

        Schema::create('order_message_stops', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('shop_order_id')->nullable()->constrained('shop_orders')->cascadeOnDelete();
            $table->string('event', 20);
            $table->timestamps();

            $table->unique(['user_id', 'event']);
            $table->unique('shop_order_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE order_sms ADD CONSTRAINT order_sms_status_check CHECK (status IN ('queued', 'sending', 'sent', 'failed', 'skipped'))");
            DB::statement("ALTER TABLE order_sms ADD CONSTRAINT order_sms_payer_check CHECK (payer IN ('platform', 'seller'))");
            DB::statement('ALTER TABLE order_message_stops ADD CONSTRAINT order_message_stops_one_check CHECK ((user_id IS NULL) <> (shop_order_id IS NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_message_stops');
        Schema::dropIfExists('order_sms');
    }
};
