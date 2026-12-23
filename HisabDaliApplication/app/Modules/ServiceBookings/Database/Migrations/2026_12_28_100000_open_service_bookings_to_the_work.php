<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M81.06 to M81.09 A booking goes on after it was confirmed: on the way, begun, done; the terms that stood when it was booked; how often the time was changed. Added by hand (batch 23). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_bookings', function (Blueprint $table) {
            $table->timestamp('on_the_way_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('done_at')->nullable();
            // work, or visit_only: somebody came and looked, and the buyer did not want the quote.
            $table->string('result', 12)->nullable();
            // Times the buyer changed the day or the slot.
            $table->smallInteger('moves')->default(0);
            // What the admin's rules said when this provider was asked (ServiceCatalog\Support\ServiceTerms): commission, fees, the charge for a late cancel.
            $table->jsonb('terms')->default('{}');
            // The two were reminded of a job nobody wrote anything about.
            $table->timestamp('reminded_at')->nullable();
            // It came back to the buyer after its time (nobody came, or called off late): until then another one can be picked. Null = until the slot begins.
            $table->timestamp('pick_until')->nullable();
        });
        Schema::table('service_categories', function (Blueprint $table) {
            // Null = the general setting: commission in hundredths of a percent; police clearance needed or not.
            $table->integer('commission_bp')->nullable();
            $table->boolean('police_required')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            $this->checks("'requested', 'pick', 'confirmed', 'on_the_way', 'started', 'done', 'cancelled', 'lapsed'", "'waiting', 'confirmed', 'declined', 'late', 'called_off', 'left', 'done', 'no_show'");
            DB::statement('ALTER TABLE service_categories ADD CONSTRAINT service_categories_commission_check CHECK (commission_bp BETWEEN 0 AND 10000)');
        }
    }

    public function down(): void
    {
        // The states of before this batch: what was being done or is done goes back to "confirmed".
        DB::table('service_bookings')->whereIn('state', ['on_the_way', 'started', 'done'])->update(['state' => 'confirmed']);
        DB::table('service_booking_asks')->where('result', 'done')->update(['result' => 'confirmed']);
        DB::table('service_booking_asks')->where('result', 'no_show')->update(['result' => 'called_off']);

        if (DB::getDriverName() === 'pgsql') {
            $this->checks("'requested', 'pick', 'confirmed', 'cancelled', 'lapsed'", "'waiting', 'confirmed', 'declined', 'late', 'called_off', 'left'");
            DB::statement('ALTER TABLE service_categories DROP CONSTRAINT IF EXISTS service_categories_commission_check');
        }

        Schema::table('service_categories', fn (Blueprint $table) => $table->dropColumn(['commission_bp', 'police_required']));
        Schema::table('service_bookings', fn (Blueprint $table) => $table->dropColumn(['on_the_way_at', 'started_at', 'done_at', 'result', 'moves', 'terms', 'reminded_at', 'pick_until']));
    }

    private function checks(string $states, string $results): void
    {
        DB::statement('ALTER TABLE service_bookings DROP CONSTRAINT IF EXISTS service_bookings_state_check');
        DB::statement("ALTER TABLE service_bookings ADD CONSTRAINT service_bookings_state_check CHECK (state IN ($states) AND quantity > 0 AND payment IN ('cash', 'bkash', 'nagad'))");
        DB::statement('ALTER TABLE service_booking_asks DROP CONSTRAINT IF EXISTS service_booking_asks_result_check');
        DB::statement("ALTER TABLE service_booking_asks ADD CONSTRAINT service_booking_asks_result_check CHECK (result IN ($results))");
    }
};
