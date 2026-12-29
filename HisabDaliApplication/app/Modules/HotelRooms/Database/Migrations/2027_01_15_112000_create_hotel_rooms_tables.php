<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M69.01 Rooms of a hotel or guest house (batch 41): kinds of room with the
 * usual price of a night, prices of certain days, the rooms themselves (each
 * an asset hotel_room of M33) and the days a room is shut. A price that
 * nobody typed is null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_room_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('beds', 80)->nullable();
            // Guests that fit; null = not written, then nothing is warned.
            $table->unsignedSmallInteger('guests_fit')->nullable();
            // Usual price of one night.
            $table->bigInteger('price_paisa')->nullable();
            $table->string('has', 300)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'is_active', 'sort']);
        });

        Schema::create('hotel_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('type_id')->constrained('hotel_room_types')->cascadeOnDelete();
            $table->string('name', 80);
            // First and last night; both or neither.
            $table->date('from_on')->nullable();
            $table->date('to_on')->nullable();
            // sat, sun, ... ; null = every day.
            $table->jsonb('weekdays')->nullable();
            $table->bigInteger('price_paisa');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'type_id', 'from_on']);
        });

        Schema::create('hotel_rooms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('type_id')->constrained('hotel_room_types');
            $table->foreignUuid('asset_id')->unique()->constrained('assets');
            $table->string('number', 20);
            // Letters and digits only, for "is that the same room".
            $table->string('number_key', 20);
            $table->string('floor', 40)->nullable();
            $table->string('cleaning', 10)->default('clean'); // clean, dirty
            $table->timestampTz('cleaning_at')->nullable();
            $table->foreignUuid('cleaning_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 300)->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'type_id']);
        });

        Schema::create('hotel_room_shuts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('room_id')->constrained('hotel_rooms')->cascadeOnDelete();
            // First and last night it is shut; null = until somebody opens it.
            $table->date('from_on');
            $table->date('to_on')->nullable();
            $table->string('why', 200);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'from_on']);
            $table->index(['room_id', 'from_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE hotel_room_types ADD CONSTRAINT hotel_room_types_check CHECK (price_paisa IS NULL OR price_paisa >= 0)');
            DB::statement('ALTER TABLE hotel_rates ADD CONSTRAINT hotel_rates_check CHECK (price_paisa >= 0 AND (from_on IS NULL) = (to_on IS NULL) AND (from_on IS NULL OR from_on <= to_on) AND (from_on IS NOT NULL OR weekdays IS NOT NULL))');
            DB::statement("ALTER TABLE hotel_rooms ADD CONSTRAINT hotel_rooms_check CHECK (cleaning IN ('clean', 'dirty'))");
            DB::statement('ALTER TABLE hotel_room_shuts ADD CONSTRAINT hotel_room_shuts_check CHECK (to_on IS NULL OR from_on <= to_on)');
            DB::statement('CREATE UNIQUE INDEX hotel_rooms_number ON hotel_rooms (business_id, number_key) WHERE archived_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_room_shuts');
        Schema::dropIfExists('hotel_rooms');
        Schema::dropIfExists('hotel_rates');
        Schema::dropIfExists('hotel_room_types');
    }
};
