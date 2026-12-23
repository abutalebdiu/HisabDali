<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M28.01 The weather service with its key, the calls of each day, the places asked for and what was told about each day. No business and no person stands in these tables. Added by hand (batch 25). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weather_services', function (Blueprint $table) {
            $table->string('key', 20)->primary();
            // Encrypted by the model; never shown again and never in a log.
            $table->text('api_key')->nullable();
            // Failures since the last good answer; after some of them nothing is asked until paused_until.
            $table->unsignedInteger('fails')->default(0);
            $table->timestamp('paused_until')->nullable();
            $table->timestamp('last_ok_at')->nullable();
            // Our own word for what went wrong (lang weather_admin.faults), never the text of the service.
            $table->string('last_error', 20)->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->timestamps();
        });

        Schema::create('weather_calls', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->date('day');
            $table->string('service', 20);
            $table->unsignedInteger('calls')->default(0);
            $table->unsignedInteger('failed')->default(0);
            // Calls that were not made because the day's number was used up.
            $table->unsignedInteger('refused')->default(0);
            $table->timestamps();

            $table->unique(['day', 'service']);
        });

        Schema::create('weather_places', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The point of the upazila, or of the district when the upazila has none (then upazila_id is empty).
            $table->foreignUuid('district_id')->constrained('districts')->cascadeOnDelete();
            $table->foreignUuid('upazila_id')->nullable()->constrained('upazilas')->cascadeOnDelete();
            $table->string('spot', 40)->unique();
            $table->decimal('lat', 6, 2);
            $table->decimal('lng', 6, 2);
            // When a business in use was last found here, and when a page last asked for it.
            $table->timestamp('needed_at')->nullable();
            $table->timestamp('wanted_at')->nullable();
            $table->timestamp('tried_at')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->string('service', 20)->nullable();
            $table->jsonb('alerts')->nullable();
            $table->timestamps();

            $table->index(['needed_at', 'fetched_at']);
            $table->index('wanted_at');
        });

        Schema::create('weather_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('weather_place_id')->constrained('weather_places')->cascadeOnDelete();
            $table->date('day');
            // The day it was told: the last answer of that day stays, so that later one can see what had been said before.
            $table->date('told_on');
            $table->decimal('temp_min', 4, 1)->nullable();
            $table->decimal('temp_max', 4, 1)->nullable();
            $table->decimal('rain_mm', 6, 1)->nullable();
            $table->unsignedSmallInteger('rain_chance')->nullable();
            $table->decimal('wind_kmh', 5, 1)->nullable();
            $table->unsignedSmallInteger('humidity')->nullable();
            $table->string('code', 12);
            $table->string('service', 20);
            $table->timestamps();

            $table->unique(['weather_place_id', 'day', 'told_on']);
            $table->index('told_on');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE weather_days ADD CONSTRAINT weather_days_code_check CHECK (code IN ('clear', 'cloud', 'rain', 'heavy_rain', 'storm', 'fog'))");
            DB::statement('ALTER TABLE weather_days ADD CONSTRAINT weather_days_told_check CHECK (told_on <= day)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('weather_days');
        Schema::dropIfExists('weather_places');
        Schema::dropIfExists('weather_calls');
        Schema::dropIfExists('weather_services');
    }
};
