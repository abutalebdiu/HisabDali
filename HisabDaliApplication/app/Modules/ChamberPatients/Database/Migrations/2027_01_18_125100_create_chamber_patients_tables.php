<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M76.01 Patients of a chamber and their consent. That somebody comes to a
 * doctor at all is health data: only name and mobile stand here, encrypted
 * together, with a keyed hash of the mobile to find him; no illness, age,
 * sex, address and no free words, and he is no party of M10. chamber_consents
 * is a proof (law of 2026, section 5(4)): rows are only added. Written by
 * App\Modules\ChamberPatients only. Added by hand (batch 44); the page of the
 * patients started from "php artisan hisab:crud chamber_patients".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chamber_patients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->integer('number');
            // {"name", "mobile"} encrypted; both empty once the name is taken off.
            $table->text('data_enc')->nullable();
            $table->char('mobile_hash', 64)->nullable();
            // The last visit, or the day he was written down: the months of keeping count from here.
            $table->date('last_on');
            $table->timestamp('wiped_at')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'number']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'mobile_hash']);
            $table->index(['last_on', 'wiped_at']);
        });

        Schema::create('chamber_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The newest row counts.
            $table->bigInteger('seq')->generatedAs()->always()->unique();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained('chamber_patients')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->boolean('given');
            $table->date('day');
            $table->string('how', 10);
            // "given_by": the patient himself, or the guardian of somebody under 18.
            $table->string('given_by', 10);
            // Which text was agreed to (config hisabdali.chamber_patients.consent_version).
            $table->string('version', 20);
            // Who wrote it down; no foreign key, so that this row never changes.
            $table->uuid('created_by')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['business_id', 'patient_id', 'kind', 'seq']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE chamber_patients ADD CONSTRAINT chamber_patients_wiped_check CHECK ((wiped_at IS NULL) = (data_enc IS NOT NULL) AND (wiped_at IS NULL OR mobile_hash IS NULL))');
            DB::statement("ALTER TABLE chamber_consents ADD CONSTRAINT chamber_consents_check CHECK (kind IN ('data', 'sms') AND how IN ('present', 'phone', 'paper') AND given_by IN ('patient', 'guardian'))");
            // Only added to. They go with a business that is closed for good, and only then (ChamberPatients\Support\Patients::forget).
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION chamber_consents_are_final() RETURNS trigger AS $$
                BEGIN
                    IF TG_OP = 'DELETE' AND current_setting('hisabdali.chamber_forget', true) = 'on' THEN
                        RETURN OLD;
                    END IF;
                    RAISE EXCEPTION 'A consent is never changed or deleted; add a new row instead';
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER chamber_consents_final BEFORE UPDATE OR DELETE ON chamber_consents
                    FOR EACH ROW EXECUTE FUNCTION chamber_consents_are_final();
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chamber_consents');
        Schema::dropIfExists('chamber_patients');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS chamber_consents_are_final()');
        }
    }
};
