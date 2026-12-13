<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M01.03 Profile and address, M01.04 role switch: columns on users.
 * Added by hand.
 *
 *  - location_level, location_id: the lowest place the person picked
 *    (FR-M01.03-02), any of the five location tables, so the level says
 *    which table (district, upazila, union, village; a division alone is
 *    not offered). No foreign key: the id points at one of five tables. A
 *    merged place keeps its old id; the label follows replaced_by_id
 *    (SRS M01.03 §9).
 *  - address_line: free text line, at most 250 characters (BR-TXT-01).
 *  - photo_attachment_id: the active row of user_photos (stand-in for
 *    attachments, SRS "users.photo_attachment_id (addition)").
 *  - last_business_id: the business the person switched to last
 *    (M01.04 "Last used on this device"; the web keeps it in the session
 *    too). Read by the panel when the session has none.
 *
 * district and upazila (the sign-up codes, M03.10) stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('location_level', 10)->nullable();
            $table->uuid('location_id')->nullable();
            $table->string('address_line', 250)->nullable();
            $table->foreignUuid('photo_attachment_id')->nullable()->constrained('user_photos')->nullOnDelete();
            $table->foreignUuid('last_business_id')->nullable()->constrained('businesses')->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_location_level_check CHECK (location_level IS NULL OR location_level IN ('division', 'district', 'upazila', 'union', 'village'))");
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_location_pair_check CHECK ((location_level IS NULL) = (location_id IS NULL))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_location_pair_check');
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_location_level_check');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('last_business_id');
            $table->dropConstrainedForeignId('photo_attachment_id');
            $table->dropColumn(['location_level', 'location_id', 'address_line']);
        });
    }
};
