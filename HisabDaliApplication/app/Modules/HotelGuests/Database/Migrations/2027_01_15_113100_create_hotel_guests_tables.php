<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M69.03 The guest book of a hotel and the identity papers of guests (batch
 * 41). Name, from where, going where, relation and country stand encrypted
 * in data_enc; the number of a paper in number_enc (last four beside it),
 * visa and last day in the paper's data_enc, pictures as encrypted files.
 * Written by Support\Guests and Support\GuestPapers only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_guests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('stay_id')->constrained('hotel_stays')->cascadeOnDelete();
            $table->foreignUuid('room_id')->nullable()->constrained('hotel_rooms')->nullOnDelete();
            // Set when the guest is the one who booked: the name is read there and not kept twice.
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->boolean('is_first')->default(false);
            $table->text('data_enc')->nullable();
            $table->string('age_group', 10)->default('adult');
            $table->string('why', 20)->nullable();
            $table->boolean('foreign')->default(false);
            // Which paper was looked at, and that it is the same person: never its number.
            $table->string('seen_kind', 20)->nullable();
            $table->boolean('seen_same')->default(false);
            $table->boolean('signed')->default(false);
            // null = written before coming.
            $table->timestamp('in_at')->nullable();
            // Only for who leaves before the others; else the check-out of the stay counts.
            $table->timestamp('out_at')->nullable();
            $table->date('form_d_on')->nullable();
            $table->foreignUuid('form_d_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('form_d_told_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'in_at']);
            $table->index('stay_id');
        });

        Schema::create('hotel_guest_papers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('guest_id')->unique()->constrained('hotel_guests')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->text('number_enc')->nullable();
            $table->string('number_last4', 4)->nullable();
            $table->text('data_enc')->nullable();
            $table->string('front_path', 200)->nullable();
            $table->string('back_path', 200)->nullable();
            // As the gate said on the day it was written; a shorter time said later counts too.
            $table->unsignedSmallInteger('keep_days');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX hotel_guests_first_unique ON hotel_guests (stay_id) WHERE is_first');
            DB::statement("ALTER TABLE hotel_guests ADD CONSTRAINT hotel_guests_age_check CHECK (age_group IN ('adult', 'child'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_guest_papers');
        Schema::dropIfExists('hotel_guests');
    }
};
