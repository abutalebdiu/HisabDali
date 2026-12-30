<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M84.01 Vehicles of the customers of a garage (batch 47): the vehicle, whose
 * it was from when to when, and what its meter said. The owner is a party: no
 * name or mobile of a person stands here but the driver's name as a word. No
 * chassis or engine number, no papers, no NID: there is no field for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garage_vehicles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // Whose it is now.
            $table->foreignUuid('party_id')->constrained('parties');
            // As typed, and one key however it was typed (Vehicles\Support\RegNo).
            $table->string('reg_no', 40)->nullable();
            $table->string('reg_key', 60)->nullable();
            // In own words, when there is no number.
            $table->string('name', 80)->nullable();
            $table->string('kind', 12);
            $table->string('model', 80)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('colour', 30)->nullable();
            $table->string('driver', 60)->nullable();
            $table->string('note', 500)->nullable();
            // on or away.
            $table->string('state', 8)->default('on');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'state', 'updated_at']);
            $table->index(['party_id']);
        });

        // One vehicle for one number.
        DB::statement('CREATE UNIQUE INDEX garage_vehicles_one_number ON garage_vehicles (business_id, reg_key) WHERE reg_key IS NOT NULL');

        Schema::create('garage_vehicle_owners', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('vehicle_id')->constrained('garage_vehicles')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            // Days in Dhaka; null = still his.
            $table->date('from_on');
            $table->date('until_on')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'from_on']);
        });

        DB::statement('CREATE UNIQUE INDEX garage_vehicle_owners_now ON garage_vehicle_owners (vehicle_id) WHERE until_on IS NULL');

        Schema::create('garage_vehicle_readings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('vehicle_id')->constrained('garage_vehicles')->cascadeOnDelete();
            $table->date('read_on');
            $table->unsignedInteger('km');
            // Less than before, and somebody said why: another meter, or it was wrong. Counting starts anew here.
            $table->boolean('odd')->default(false);
            // The job it was read for (garage_jobs.id = operations.id); one reading for one job.
            $table->foreignUuid('job_id')->nullable()->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'read_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('garage_vehicle_readings');
        Schema::dropIfExists('garage_vehicle_owners');
        Schema::dropIfExists('garage_vehicles');
    }
};
