<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M76.01 The lawyer's opinion without which no chamber keeps the name or
 * mobile number of a patient (batch 44), on the pattern of
 * hotel_paper_gates. One row that nobody shut = open for the platform; no
 * row = shut, which is how it starts. A row is never deleted or changed,
 * only shut with a reason. Written by Support\PatientGates only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chamber_patient_gates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('lawyer', 150);
            $table->date('opinion_on');
            $table->string('words', 2000);
            // Months after the last visit that a name is kept, then it goes by itself.
            $table->unsignedSmallInteger('keep_months');
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('shut_at')->nullable();
            $table->foreignUuid('shut_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shut_reason', 500)->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE chamber_patient_gates ADD CONSTRAINT chamber_patient_gates_shut_check CHECK ((shut_at IS NULL) = (shut_reason IS NULL) AND keep_months >= 1)');
            DB::statement('CREATE UNIQUE INDEX chamber_patient_gates_open_unique ON chamber_patient_gates ((1)) WHERE shut_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chamber_patient_gates');
    }
};
