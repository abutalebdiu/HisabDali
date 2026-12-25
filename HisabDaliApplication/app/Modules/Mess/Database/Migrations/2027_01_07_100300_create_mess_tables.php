<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M54.01 The people of a mess, its rooms and seats, and who has which seat
 * from when until when. A row of mess_members is one time somebody belongs to
 * the mess: who comes back later gets a new row, and his money follows the
 * party. Name and mobile stand in the party (M10). Added by hand (batch 33).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mess_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignUuid('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->date('joined_on');
            // The last day in the mess; null = still here.
            $table->date('left_on')->nullable();
            // Lives here without eating from the common pot when false.
            $table->boolean('eats')->default(true);
            // Meals of an ordinary day in hundredths: {"breakfast": 0, "lunch": 100, "dinner": 100}.
            $table->jsonb('usual');
            $table->boolean('sms_ok')->default(false);
            $table->date('sms_ok_on')->nullable();
            $table->foreignUuid('sms_ok_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'joined_on']);
            $table->unique(['business_id', 'form_key']);
        });

        Schema::create('mess_rooms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('floor', 20)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'name']);
        });

        Schema::create('mess_seats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('room_id')->constrained('mess_rooms')->cascadeOnDelete();
            $table->string('label', 20);
            // Rent of this seat for a month, when seats differ: the measure by which the rent of the mess is shared (M54.05).
            $table->bigInteger('rent_paisa')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'room_id']);
        });

        Schema::create('mess_stays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('seat_id')->constrained('mess_seats')->cascadeOnDelete();
            $table->foreignUuid('member_id')->constrained('mess_members')->cascadeOnDelete();
            $table->date('from_on');
            $table->date('until_on')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'member_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE mess_members ADD CONSTRAINT mess_members_days_check CHECK (left_on IS NULL OR left_on >= joined_on)');
            DB::statement('ALTER TABLE mess_seats ADD CONSTRAINT mess_seats_rent_check CHECK (rent_paisa IS NULL OR rent_paisa >= 0)');
            DB::statement('ALTER TABLE mess_stays ADD CONSTRAINT mess_stays_days_check CHECK (until_on IS NULL OR until_on >= from_on)');
            // One person is in the mess once at a time, one login is one member, and one seat has one person.
            DB::statement('CREATE UNIQUE INDEX mess_members_here_once ON mess_members (business_id, party_id) WHERE left_on IS NULL');
            DB::statement('CREATE UNIQUE INDEX mess_members_login_once ON mess_members (membership_id) WHERE left_on IS NULL AND membership_id IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX mess_stays_one_now ON mess_stays (seat_id) WHERE until_on IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mess_stays');
        Schema::dropIfExists('mess_seats');
        Schema::dropIfExists('mess_rooms');
        Schema::dropIfExists('mess_members');
    }
};
