<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M46.03 Proofs shown to the customer of a press, numbered per job, and what he said (batch 29). Written by
 * App\Modules\PressProofs\Support\Proofs. No picture of the proof is kept: only words and where the file lies.
 * press_jobs.advance_paisa: an advance agreed for this one job, in place of the percent of the settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('press_proofs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('job_id')->constrained('press_jobs')->cascadeOnDelete();
            $table->smallInteger('no');
            $table->date('shown_on');
            $table->string('way', 10);
            $table->string('what', 300)->nullable();
            $table->string('file_place', 200)->nullable();
            $table->string('state', 10)->default('waiting');
            $table->date('answered_on')->nullable();
            $table->string('answer_by', 100)->nullable();
            // What has to be changed, or why it was taken back.
            $table->string('answer', 500)->nullable();
            $table->foreignUuid('answered_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['job_id', 'no']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'shown_on']);
        });

        DB::statement("ALTER TABLE press_proofs ADD CONSTRAINT press_proofs_state_check CHECK (state IN ('waiting', 'agreed', 'change', 'withdrawn'))");
        DB::statement("ALTER TABLE press_proofs ADD CONSTRAINT press_proofs_way_check CHECK (way IN ('paper', 'whatsapp', 'email', 'meeting', 'other'))");

        Schema::table('press_jobs', fn (Blueprint $table) => $table->bigInteger('advance_paisa')->nullable());
    }

    public function down(): void
    {
        Schema::table('press_jobs', fn (Blueprint $table) => $table->dropColumn('advance_paisa'));
        Schema::dropIfExists('press_proofs');
    }
};
