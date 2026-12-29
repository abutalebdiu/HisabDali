<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M74.01 Batches of a coaching centre beside their groups (edu_groups keeps
 * name, seats and who is in it), the teachers by name, and days on which the
 * whole centre is closed. Lessons are schedules of M41 (class_time). Generated
 * by "php artisan hisab:crud coaching_batches" and "coaching_teachers", then
 * hand-edited (batch 43).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edu_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('group_id')->unique()->constrained('edu_groups')->cascadeOnDelete();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->string('subject', 80)->nullable();
            $table->date('starts_on');
            // As planned; closed_on is the day it really ended.
            $table->date('ends_on')->nullable();
            $table->string('state', 10)->default('planned');
            $table->string('reason', 300)->nullable();
            $table->date('closed_on')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state']);
        });
        DB::statement("alter table edu_batches add constraint edu_batches_state check (state in ('planned', 'running', 'finished', 'cancelled'))");

        Schema::create('edu_teachers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Name and mobile stand there once, without any role.
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->string('subject', 80)->nullable();
            $table->string('state', 10)->default('active');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });
        DB::statement("alter table edu_teachers add constraint edu_teachers_state check (state in ('active', 'left'))");

        Schema::create('edu_days_off', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('why', 120);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'day']);
        });
    }

    public function down(): void
    {
        foreach (['edu_days_off', 'edu_teachers', 'edu_batches'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
