<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M42.02 Visits to a salon: booked before, or walked in and given a serial
 * number. The visit is an operation of the type appointment (code AT-…,
 * status); this row has the same id and keeps what needs a column of its own.
 * What is done and by whom stands in appointment_lines, one after the other.
 * Written only by App\Modules\Appointments\Support\Visits. Added by hand
 * (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties');
            // booking (agreed before) or walk_in.
            $table->string('kind', 8);
            // As operations.status, kept in step by Visits.
            $table->string('state', 10)->default('planned');
            // Somebody who walks in may give no name: then the serial number is the name.
            $table->string('customer_name', 100)->nullable();
            $table->string('mobile', 20)->nullable();
            // The day in Dhaka, the first line's beginning and the last one's end.
            $table->date('day');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            // The time that was promised to a booking; it stays when the work begins earlier or later.
            $table->timestampTz('booked_at')->nullable();
            // Agreed on purpose outside the hours of work.
            $table->boolean('outside')->default(false);
            // Number of the day in the order people came; a booking gets it when the person is here.
            $table->unsignedSmallInteger('serial')->nullable();
            $table->timestampTz('came_at')->nullable();
            $table->timestampTz('began_at')->nullable();
            $table->timestampTz('done_at')->nullable();
            // Who called it off: customer, salon or mistake.
            $table->string('cancelled_by', 10)->nullable();
            // The bill (M42.03); no foreign key, that table comes later. no_bill: somebody said that none is needed.
            $table->uuid('salon_bill_id')->nullable()->index();
            $table->string('no_bill', 120)->nullable();
            // Visits made together (every N weeks).
            $table->uuid('repeat_id')->nullable();
            $table->string('note', 250)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'day', 'serial']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day', 'state']);
            $table->index(['business_id', 'party_id', 'starts_at']);
            $table->index('repeat_id');
        });

        Schema::create('appointment_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignUuid('service_id')->constrained('salon_services');
            $table->foreignUuid('staff_id')->nullable()->constrained('salon_staff')->nullOnDelete();
            // The customer had no wish: whoever is free first may do it.
            $table->boolean('any_staff')->default(false);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->unsignedSmallInteger('minutes');
            // The price when it was written; null = the service had none. The bill has the last word.
            $table->bigInteger('price_paisa')->nullable();
            // A time that was promised (the visit is planned).
            $table->boolean('held')->default(true);
            $table->timestamps();

            $table->index(['appointment_id', 'position']);
            $table->index(['business_id', 'starts_at']);
            $table->index(['staff_id', 'starts_at']);
            $table->index('service_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_state_check CHECK (state IN ('planned', 'waiting', 'active', 'completed', 'no_show', 'cancelled') AND kind IN ('booking', 'walk_in') AND id = operation_id AND ends_at > starts_at)");
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_cancelled_check CHECK (cancelled_by IS NULL OR cancelled_by IN ('customer', 'salon', 'mistake'))");
            DB::statement('ALTER TABLE appointment_lines ADD CONSTRAINT appointment_lines_time_check CHECK (ends_at > starts_at AND minutes BETWEEN 1 AND 1440 AND (price_paisa IS NULL OR price_paisa >= 0))');
            // Two promised times of one person never lie over each other, whatever the program does. A box (person across, time up)
            // instead of a range, because a range beside a uuid would need the extension btree_gist, which a server may not have.
            DB::statement("ALTER TABLE appointment_lines ADD CONSTRAINT appointment_lines_no_double EXCLUDE USING gist (box(point(uuid_hash(staff_id)::float8, EXTRACT(EPOCH FROM (starts_at AT TIME ZONE 'UTC'))::float8), point(uuid_hash(staff_id)::float8, EXTRACT(EPOCH FROM (ends_at AT TIME ZONE 'UTC'))::float8 - 1)) WITH &&) WHERE (held AND staff_id IS NOT NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_lines');
        Schema::dropIfExists('appointments');
    }
};
