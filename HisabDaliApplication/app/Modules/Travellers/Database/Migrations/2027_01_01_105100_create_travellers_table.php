<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M44.02 Who travels with the agency (batch 27; Audit A-04).
 *
 * Passport, visa and hajj numbers, the birth day, mobiles, the vaccine and a
 * remark on health are encrypted (EncryptsSensitive); the last four signs
 * stay readable, and a hash finds the same passport again. Only the last
 * days of passport and visa are plain, because lists ask for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travellers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The customer who books and pays: one for a whole family.
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('relation', 40)->nullable();
            // As it stands in the passport, and in Bangla on wish.
            $table->string('name', 120);
            $table->string('name_bn', 120)->nullable();
            $table->text('birth_on_enc')->nullable();
            // m, f, x, as the passport says it; optional.
            $table->string('sex', 1)->nullable();
            $table->string('nationality', 60)->default('Bangladeshi');
            $table->text('mobile_enc')->nullable();
            $table->string('mobile_last4', 4)->nullable();
            $table->string('emergency_name', 120)->nullable();
            $table->text('emergency_mobile_enc')->nullable();
            $table->string('emergency_mobile_last4', 4)->nullable();

            $table->text('passport_enc')->nullable();
            $table->string('passport_hash', 64)->nullable();
            $table->string('passport_last4', 4)->nullable();
            $table->date('passport_issued_on')->nullable();
            $table->date('passport_until')->nullable();

            $table->string('visa_country', 60)->nullable();
            $table->string('visa_kind', 40)->nullable();
            $table->text('visa_enc')->nullable();
            $table->string('visa_last4', 4)->nullable();
            $table->date('visa_until')->nullable();

            // conjugate, polysaccharide, unknown; the day it was given; the last day of the certificate when it is typed.
            $table->text('vaccine_kind_enc')->nullable();
            $table->text('vaccine_on_enc')->nullable();
            $table->text('vaccine_until_enc')->nullable();

            $table->text('hajj_prereg_enc')->nullable();
            $table->string('hajj_prereg_last4', 4)->nullable();
            $table->text('hajj_tracking_enc')->nullable();
            $table->string('hajj_tracking_last4', 4)->nullable();

            // Wheelchair, medicine: only with a yes of the person.
            $table->text('health_note_enc')->nullable();
            $table->timestamp('health_agreed_at')->nullable();
            $table->foreignUuid('health_agreed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->boolean('active')->default(true);
            // Papers and numbers taken away, after the last journey or on request.
            $table->timestamp('cleared_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'active', 'name']);
            $table->index('party_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX travellers_passport_unique ON travellers (business_id, passport_hash) WHERE passport_hash IS NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('travellers');
    }
};
