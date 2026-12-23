<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M81.15 A complaint can be about a booking of a service, and the provider
 * can write to HisabDali about a buyer. by_side says who made it; user_id and
 * person_* are the buyer in both cases. Added by hand (batch 23).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->foreignUuid('service_booking_id')->nullable()->constrained('service_bookings')->restrictOnDelete();
            $table->string('by_side', 10)->default('buyer');

            $table->index('service_booking_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            $this->closedBy("'buyer', 'seller', 'support', 'system'");
            // About one thing only; a service always has its provider; only a provider of a service complains about a buyer.
            DB::statement("ALTER TABLE complaints ADD CONSTRAINT complaints_service_check CHECK (by_side IN ('buyer', 'seller') AND (service_booking_id IS NULL OR (business_id IS NOT NULL AND seller_order_id IS NULL)) AND (by_side = 'buyer' OR service_booking_id IS NOT NULL))");
            // One open complaint of a side about one provider of a booking; the buyer may have picked another one meanwhile.
            DB::statement("CREATE UNIQUE INDEX complaints_open_service_unique ON complaints (service_booking_id, business_id, by_side) WHERE state = 'open' AND service_booking_id IS NOT NULL");
        }
    }

    public function down(): void
    {
        // They stay as complaints about something else: one of a provider without the buyer's account, who must not take it for their own.
        DB::table('complaints')->where('by_side', 'seller')->update(['user_id' => null]);
        DB::table('complaints')->whereNotNull('service_booking_id')->update(['kind' => 'other']);
        DB::table('complaints')->whereNotNull('service_booking_id')->whereIn('result', ['provider_fault', 'buyer_fault'])->update(['result' => 'other']);
        DB::table('complaints')->where('closed_by', 'seller')->update(['closed_by' => 'system']);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS complaints_open_service_unique');
            DB::statement('ALTER TABLE complaints DROP CONSTRAINT IF EXISTS complaints_service_check');
            $this->closedBy("'buyer', 'support', 'system'");
        }

        Schema::table('complaints', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_booking_id');
            $table->dropColumn('by_side');
        });
    }

    private function closedBy(string $who): void
    {
        DB::statement('ALTER TABLE complaints DROP CONSTRAINT IF EXISTS complaints_closed_check');
        DB::statement("ALTER TABLE complaints ADD CONSTRAINT complaints_closed_check CHECK ((state = 'open') = (closed_at IS NULL) AND (closed_by IS NULL OR closed_by IN ($who)))");
    }
};
