<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M41.03 job_runs: one row per run of a scheduled job (FR-M41.03-10), so
 * the owner of the platform can see that the nightly schedule run and the
 * morning reminder run happened and what they did. Written by hand.
 * Generic on purpose: later nightly jobs (M13.13 regular bills, data
 * retention) can write here too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // schedule.generate, schedule.remind ...
            $table->string('job', 60);
            $table->date('run_for');
            $table->string('status', 20)->default('running');
            $table->jsonb('counts')->default('{}');
            $table->text('error')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['job', 'run_for']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_runs');
    }
};
