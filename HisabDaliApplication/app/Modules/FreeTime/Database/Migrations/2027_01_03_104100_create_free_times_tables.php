<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M47.01 Hours worked on the projects of a freelancer or an IT agency (batch 29).
 *
 * free_times is one piece of work of one person on one day, in whole
 * minutes. free_clocks is a clock that runs now: one for each member. A
 * clock that is forgotten counts nothing by itself: the person types how
 * long it really was. Written only by App\Modules\FreeTime\Support\Time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('free_times', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('free_projects')->cascadeOnDelete();
            // Whose hours: a member with a login, or a person of M10 (FreeTeam) somebody writes for.
            $table->foreignUuid('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('person_name', 120);
            $table->date('on_day');
            $table->unsignedInteger('minutes');
            $table->string('words', 300)->nullable();
            $table->boolean('billable')->default(true);
            // When it came from the clock.
            $table->timestamp('started_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            // The invoice (free_invoices, M47.02) it stands on; set by Time::billed().
            $table->uuid('invoice_id')->nullable()->index();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'on_day']);
            $table->index(['project_id', 'on_day']);
            $table->index(['membership_id', 'on_day']);
            $table->index(['party_id', 'on_day']);
        });

        Schema::create('free_clocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // One clock at a time.
            $table->foreignUuid('membership_id')->unique()->constrained('memberships')->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('free_projects')->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->string('words', 300)->nullable();
            $table->boolean('billable')->default(true);
            // When the person was told that it still runs.
            $table->timestamp('told_at')->nullable();
            $table->timestamps();
            $table->index('project_id');
            $table->index(['business_id', 'started_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE free_times ADD CONSTRAINT free_times_minutes_check CHECK (minutes BETWEEN 1 AND 1440)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('free_clocks');
        Schema::dropIfExists('free_times');
    }
};
