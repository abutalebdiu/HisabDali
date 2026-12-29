<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M74.03, M75.03 What became of the lessons: held or not, who taught, and at a
 * coaching centre who came. The timetable itself stays in the schedules of M41
 * (EduBatches\Support\Lessons); a row is written only when somebody says what
 * was on that day. Written by App\Modules\EduDays\Support\Sessions only. Added
 * by hand (batch 44).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('edu_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // coaching, tutor
            $table->string('house', 10);
            $table->foreignUuid('group_id')->constrained('edu_groups')->cascadeOnDelete();
            // Which lesson of the timetable; null for one beside it.
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            $table->date('day');
            // HH:MM; '' for an extra day of a tutor without a time.
            $table->string('from_time', 5)->default('');
            $table->string('until_time', 5)->default('');
            $table->string('state', 10);
            // Why it was not: teacher, student, holiday, other. No free words.
            $table->string('why', 10)->nullable();
            // Who really taught.
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->boolean('extra')->default(false);
            // When who came was last written (the SMS waits a while after it).
            $table->timestampTz('taken_at')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['group_id', 'day', 'from_time']);
            $table->index(['business_id', 'house', 'day']);
            $table->index('party_id');
        });
        DB::statement("alter table edu_sessions add constraint edu_sessions_words check (house in ('coaching', 'tutor') and state in ('held', 'missed') and (why is null or why in ('teacher', 'student', 'holiday', 'other')) and (state = 'missed' or why is null))");

        Schema::create('edu_presences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('session_id')->constrained('edu_sessions')->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained('edu_students')->cascadeOnDelete();
            // present, late, absent, told (said before; no reason is asked)
            $table->string('state', 10);
            $table->timestamps();
            $table->unique(['session_id', 'student_id']);
            $table->index('student_id');
        });
        DB::statement("alter table edu_presences add constraint edu_presences_state check (state in ('present', 'late', 'absent', 'told'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('edu_presences');
        Schema::dropIfExists('edu_sessions');
    }
};
