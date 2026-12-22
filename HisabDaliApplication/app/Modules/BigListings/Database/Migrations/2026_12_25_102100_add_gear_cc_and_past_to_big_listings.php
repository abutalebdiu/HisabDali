<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.16 A vehicle in the shop says the same things as one in the personal
 * ads: the gear, the engine and what happened to it before, with the same
 * codes. All three may stay empty, and what is there already has none.
 * Added by hand (batch 20).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('big_listings', function (Blueprint $table) {
            $table->string('gear', 10)->nullable();
            $table->integer('cc')->nullable();
            $table->string('past', 20)->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE big_listings ADD CONSTRAINT big_listings_ride_check CHECK ((gear IS NULL OR gear IN ('manual', 'auto')) AND (cc IS NULL OR cc > 0) AND (past IS NULL OR past IN ('first_owner', 'second_owner', 'needs_repair', 'accident')))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE big_listings DROP CONSTRAINT IF EXISTS big_listings_ride_check');
        }

        Schema::table('big_listings', function (Blueprint $table) {
            $table->dropColumn(['gear', 'cc', 'past']);
        });
    }
};
