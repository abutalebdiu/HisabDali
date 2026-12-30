<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M84.02 Job cards of a garage (batch 47): a job is an operation garage_job
 * with the same id; the customer's problems, the lines of the work and parts,
 * what the customer agreed to, and the steps. The customer is a party: no
 * mobile here. Money is read from the vouchers (GarageBills).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garage_jobs', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('vehicle_id')->constrained('garage_vehicles');
            // The customer of this job; stays when the vehicle gets a new owner.
            $table->foreignUuid('party_id')->constrained('parties');
            // Own running number of the business: on the slip and on every page.
            $table->unsignedInteger('serial');
            // state as operations.status, kept in step; step is where the work is.
            $table->string('state', 10)->default('planned');
            $table->string('step', 14)->default('taken');
            // Work that came back: the job of the first time; free = a person said it is under warranty.
            $table->uuid('parent_id')->nullable();
            $table->boolean('free')->default(false);
            $table->unsignedInteger('km')->nullable();
            $table->string('fuel', 30)->nullable();
            // What was left in the vehicle, and marks seen on it, in words.
            $table->string('inside', 200)->nullable();
            $table->string('marks', 200)->nullable();
            $table->timestampTz('taken_at');
            $table->date('promised_on')->nullable();
            $table->string('note', 500)->nullable();
            // What it waits for, in words, while the step is waiting_parts.
            $table->string('wait_words', 200)->nullable();
            // done or refused (the customer did not want the work), once it is ready.
            $table->string('outcome', 10)->nullable();
            $table->string('out_reason', 200)->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->date('delivered_on')->nullable();
            // Who took the vehicle home, in a word.
            $table->string('taken_by', 60)->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'serial']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'promised_on']);
            $table->index(['business_id', 'taken_at']);
            $table->index(['vehicle_id', 'taken_at']);
            $table->index(['party_id', 'taken_at']);
        });

        Schema::table('garage_jobs', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('garage_jobs')->nullOnDelete();
        });

        Schema::create('garage_job_problems', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('job_id')->constrained('garage_jobs')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            // In the words of the customer, and what the mechanic found.
            $table->string('words', 300);
            $table->string('found', 500)->nullable();
            // open, done or not_done (with a reason).
            $table->string('state', 10)->default('open');
            $table->string('reason', 200)->nullable();
            $table->timestamps();

            $table->index(['job_id', 'position']);
        });

        Schema::create('garage_job_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('job_id')->constrained('garage_jobs')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('problem_id')->nullable()->constrained('garage_job_problems')->nullOnDelete();
            $table->unsignedSmallInteger('position');
            // labour, part (out of the stock), outside (brought from another shop) or own (the customer brought it).
            $table->string('kind', 10);
            $table->foreignUuid('item_id')->nullable()->constrained('items');
            $table->foreignUuid('work_id')->nullable()->constrained('garage_works')->nullOnDelete();
            $table->string('name', 120);
            $table->decimal('qty', 12, 3)->default(1);
            $table->string('unit', 20)->nullable();
            // For one; null = not known yet.
            $table->bigInteger('price_paisa')->nullable();
            // estimate, or added after the customer had said yes.
            $table->string('stage', 10)->default('estimate');
            $table->timestampTz('done_at')->nullable();
            $table->foreignUuid('done_by')->nullable()->constrained('users')->nullOnDelete();
            // stands or dropped.
            $table->string('state', 10)->default('stands');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['job_id', 'position']);
            $table->index(['business_id', 'item_id']);
        });

        // What the customer agreed to. A row is never changed: more work, a new row.
        Schema::create('garage_job_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('job_id')->constrained('garage_jobs')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // The sum he said yes to, and what the lines came to then.
            $table->bigInteger('agreed_paisa');
            $table->bigInteger('estimate_paisa');
            // Who said it, in a word; null = the customer himself.
            $table->string('said_by', 60)->nullable();
            // here, phone, message or paper.
            $table->string('how', 10);
            $table->date('said_on');
            $table->string('words', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');

            $table->index(['job_id', 'created_at']);
        });

        Schema::create('garage_job_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('job_id')->constrained('garage_jobs')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('from_step', 14);
            $table->string('to_step', 14);
            // What the job had before, so that one press takes it back.
            $table->jsonb('before');
            $table->foreignUuid('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('made_at');
            $table->timestampTz('undone_at')->nullable();

            $table->index(['job_id', 'made_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('garage_job_moves');
        Schema::dropIfExists('garage_job_consents');
        Schema::dropIfExists('garage_job_lines');
        Schema::dropIfExists('garage_job_problems');
        Schema::dropIfExists('garage_jobs');
    }
};
