<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M77.03 The lawyer's opinion without which no diagnostic centre reckons money
 * for a referring doctor (batch 45), on the pattern of chamber_patient_gates.
 * One row that nobody shut = open for the platform; no row = shut, which is
 * how it starts. A row is never deleted or changed, only shut with a reason.
 * Written by Support\ReferralGates only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diag_referral_gates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('lawyer', 150);
            $table->date('opinion_on');
            $table->string('words', 2000);
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('shut_at')->nullable();
            $table->foreignUuid('shut_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shut_reason', 500)->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE diag_referral_gates ADD CONSTRAINT diag_referral_gates_shut_check CHECK ((shut_at IS NULL) = (shut_reason IS NULL))');
            DB::statement('CREATE UNIQUE INDEX diag_referral_gates_open_unique ON diag_referral_gates ((1)) WHERE shut_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('diag_referral_gates');
    }
};
