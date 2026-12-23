<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M81.04, M81.05 Bookings of services: what, where, when, which provider at which price, every provider that was asked, pictures, steps and SMS. Added by hand (batch 22). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // SB-YYMMDD-0001; the same row of numbers as the older requests (site_messages).
            $table->string('number', 20)->unique();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            // requested (waits for the provider), pick (declined, too late or called off: the buyer picks another), confirmed, cancelled, lapsed.
            $table->string('state', 12)->default('requested');
            $table->foreignUuid('service_item_id')->constrained('service_items')->restrictOnDelete();
            $table->foreignUuid('service_option_id')->nullable()->constrained('service_options')->nullOnDelete();
            // As they were when it was booked: {"bn": …, "en": …}.
            $table->jsonb('service_name');
            $table->jsonb('option_name')->nullable();
            $table->string('price_type', 12);
            $table->smallInteger('quantity')->default(1);
            // The provider asked now, or the last one; its price is locked for this booking.
            $table->foreignUuid('service_provider_id')->nullable()->constrained('service_providers')->nullOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->string('provider_name', 100);
            $table->bigInteger('unit_paisa')->nullable();
            $table->bigInteger('visit_paisa')->nullable();
            $table->bigInteger('estimate_paisa')->nullable();
            $table->smallInteger('warranty_days')->default(0);
            $table->date('day');
            $table->string('slot', 5);
            // When the slot begins and ends, for the jobs.
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('district', 40);
            $table->string('upazila', 80);
            // The provider sees them only after confirming.
            $table->string('address', 300);
            $table->string('buyer_name', 100);
            $table->string('buyer_mobile', 20);
            $table->string('problem', 500)->nullable();
            // How the buyer will pay after the work.
            $table->string('payment', 10)->default('cash');
            $table->timestamp('answer_by')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_by', 10)->nullable();
            $table->string('close_reason', 250)->nullable();
            // Made when the form was opened: a button pressed twice books once.
            $table->uuid('form_key')->unique();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['business_id', 'state', 'day']);
            $table->index(['service_provider_id', 'day', 'slot']);
            $table->index(['state', 'answer_by']);
        });

        // Every provider that was asked: who, at what price, and what came of it.
        Schema::create('service_booking_asks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            $table->foreignUuid('service_provider_id')->nullable()->constrained('service_providers')->nullOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->string('provider_name', 100);
            // The time it was asked for: the buyer may pick another day with the next one.
            $table->date('day');
            $table->string('slot', 5);
            $table->bigInteger('unit_paisa')->nullable();
            $table->bigInteger('visit_paisa')->nullable();
            $table->bigInteger('estimate_paisa')->nullable();
            // waiting, confirmed, declined, late (no answer in time), called_off (after confirming), left (the buyer went elsewhere or cancelled).
            $table->string('result', 12)->default('waiting');
            $table->string('reason', 250)->nullable();
            $table->timestamp('asked_at');
            $table->timestamp('answer_by')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['service_booking_id', 'asked_at']);
            $table->index(['service_provider_id', 'result']);
            $table->index(['business_id', 'asked_at']);
        });

        Schema::create('service_booking_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            $table->string('file_path', 200);
            $table->integer('position')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('service_booking_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            $table->string('action', 20);
            // buyer, provider, system, admin.
            $table->string('side', 10);
            $table->string('note', 250)->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['service_booking_id', 'created_at']);
        });

        // SMS about bookings, paid by HisabDali; each kind is a switch of the admin and off at the start.
        Schema::create('service_sms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            $table->string('event', 20);
            $table->string('mobile', 20);
            $table->string('body', 640);
            $table->smallInteger('segments')->default(1);
            $table->string('status', 10)->default('queued');
            $table->string('reason', 60)->nullable();
            $table->string('dedupe_key', 160)->unique();
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_for']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_bookings ADD CONSTRAINT service_bookings_state_check CHECK (state IN ('requested', 'pick', 'confirmed', 'cancelled', 'lapsed') AND quantity > 0 AND payment IN ('cash', 'bkash', 'nagad'))");
            DB::statement("ALTER TABLE service_booking_asks ADD CONSTRAINT service_booking_asks_result_check CHECK (result IN ('waiting', 'confirmed', 'declined', 'late', 'called_off', 'left'))");
            // One provider is asked at a time.
            DB::statement("CREATE UNIQUE INDEX service_booking_asks_open_once ON service_booking_asks (service_booking_id) WHERE result IN ('waiting', 'confirmed')");
        }
    }

    public function down(): void
    {
        foreach (['service_sms', 'service_booking_steps', 'service_booking_photos', 'service_booking_asks', 'service_bookings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
