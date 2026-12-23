<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M37.06 Accidents, damage and fines of vehicles. What happened is an
 * activity (M41: type vehicle_accident or traffic_fine, without an
 * operation; the story in its note, the place, the other side and whether
 * somebody was hurt in its JSON). Next to it: what is searched, sorted and
 * reminded of, every sum with its voucher, and the private pictures. Written
 * only by App\Modules\VehicleIncidents\Support\{Incidents, IncidentMoney,
 * IncidentPhotos}. Added by hand (batch 24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('activity_id')->unique()->constrained('activities')->restrictOnDelete();
            $table->string('kind', 10);
            $table->date('day');
            // The time in Asia/Dhaka, when somebody knows it.
            $table->time('at')->nullable();
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();
            $table->foreignUuid('driver_id')->nullable()->constrained('drivers')->restrictOnDelete();
            // duty: found by who had the duty then; hand: chosen by a person.
            $table->string('driver_from', 5)->nullable();
            // Number of the police diary (GD) or the case; only for those who may write incidents.
            $table->string('police_no', 60)->nullable();
            $table->string('state', 10)->default('open');
            $table->date('settled_on')->nullable();
            $table->foreignUuid('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('expected_paisa')->nullable();
            // The last day to pay a fine.
            $table->date('deadline_on')->nullable();
            $table->string('insurance', 10)->default('none');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
            $table->index(['business_id', 'asset_id', 'day']);
            $table->index(['business_id', 'driver_id', 'day']);
        });

        Schema::create('vehicle_incident_money', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('vehicle_incident_id')->constrained('vehicle_incidents')->restrictOnDelete();
            // cost: 5955; share: what the driver bears, 1100; recovery: what an insurer or the other side gave.
            $table->string('kind', 10);
            // Of a cost: repair, treatment ...; of a recovery: insurer, other_side, other.
            $table->string('what', 15)->nullable();
            $table->date('day');
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->bigInteger('amount_paisa');
            $table->string('note', 200)->nullable();
            // Whether it still counts is the voucher's status, never kept here.
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index('vehicle_incident_id');
            $table->index(['business_id', 'party_id', 'kind']);
        });

        Schema::create('vehicle_incident_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('vehicle_incident_id')->constrained('vehicle_incidents')->cascadeOnDelete();
            // scene: the vehicle and the place; paper: a slip, a diary, a bill, only for those who may write incidents.
            $table->string('kind', 10);
            // A file on the private disk, drawn again and encrypted.
            $table->string('file_path', 200);
            $table->char('file_hash', 64);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->unique(['vehicle_incident_id', 'file_hash']);
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE vehicle_incidents ADD CONSTRAINT vehicle_incidents_kind_check CHECK (kind IN ('accident', 'damage', 'fine'))");
            DB::statement("ALTER TABLE vehicle_incidents ADD CONSTRAINT vehicle_incidents_state_check CHECK (state IN ('open', 'settled', 'cancelled') AND (state = 'settled') = (settled_on IS NOT NULL))");
            DB::statement("ALTER TABLE vehicle_incidents ADD CONSTRAINT vehicle_incidents_insurance_check CHECK (insurance IN ('none', 'asked', 'agreed', 'refused'))");
            DB::statement('ALTER TABLE vehicle_incidents ADD CONSTRAINT vehicle_incidents_expected_check CHECK (expected_paisa IS NULL OR expected_paisa > 0)');
            DB::statement("ALTER TABLE vehicle_incident_money ADD CONSTRAINT vehicle_incident_money_kind_check CHECK (kind IN ('cost', 'share', 'recovery') AND amount_paisa > 0 AND (kind <> 'share' OR party_id IS NOT NULL))");
            DB::statement("ALTER TABLE vehicle_incident_photos ADD CONSTRAINT vehicle_incident_photos_kind_check CHECK (kind IN ('scene', 'paper'))");
            // The reminder looks for these few only.
            DB::statement("CREATE INDEX vehicle_incidents_deadline ON vehicle_incidents (deadline_on) WHERE state = 'open' AND deadline_on IS NOT NULL");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_incident_photos');
        Schema::dropIfExists('vehicle_incident_money');
        Schema::dropIfExists('vehicle_incidents');
        // Written only for the rows that are gone now.
        DB::table('activities')->whereIn('activity_type', ['vehicle_accident', 'traffic_fine'])->delete();
    }
};
