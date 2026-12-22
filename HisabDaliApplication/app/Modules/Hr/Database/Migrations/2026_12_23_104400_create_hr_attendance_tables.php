<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M79.02 Attendance: one row for one employee on one day, every change of it,
 * and the months of a business with the totals kept when a month is closed.
 * Written only by App\Modules\Hr\Support\AttendanceWriter and MonthClose.
 * What farm workers have in labour_attendances (M07.02) is not copied here;
 * AttendanceBook reads it. Added by hand (batch 18).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_attendances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            // The day the shift began, in Asia/Dhaka: a night shift stands on its first day.
            $table->date('day');
            $table->string('mark', 10);
            // True: somebody chose the mark; false: worked out from the times.
            $table->boolean('by_hand')->default(true);
            // The shift as it was that day.
            $table->string('shift_name', 60)->nullable();
            $table->timestamp('shift_starts_at')->nullable();
            $table->timestamp('shift_ends_at')->nullable();
            $table->smallInteger('grace_minutes')->default(0);
            $table->timestamp('in_at')->nullable();
            $table->timestamp('out_at')->nullable();
            $table->integer('minutes_worked')->default(0);
            $table->integer('minutes_late')->default(0);
            $table->integer('minutes_over')->default(0);
            // The employee pressed "I am here" themself.
            $table->boolean('self_in')->default(false);
            $table->boolean('self_out')->default(false);
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'day']);
            $table->index(['business_id', 'day']);
        });

        Schema::create('hr_attendance_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('hr_attendance_id')->constrained('hr_attendances')->cascadeOnDelete();
            // sheet, day, self_in, self_out.
            $table->string('way', 10);
            $table->jsonb('old')->nullable();
            $table->jsonb('new');
            $table->string('reason', 200)->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['hr_attendance_id', 'created_at']);
        });

        Schema::create('hr_months', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // 2026-12
            $table->string('month', 7);
            $table->timestamp('closed_at')->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            // employee id => the figures of AttendanceBook::month() and the days, as they were at closing.
            $table->jsonb('totals')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'month']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hr_attendances ADD CONSTRAINT hr_attendances_mark_check CHECK (mark IN ('present', 'late', 'half', 'absent', 'leave', 'off'))");
            DB::statement('ALTER TABLE hr_attendances ADD CONSTRAINT hr_attendances_times_check CHECK ((out_at IS NULL OR (in_at IS NOT NULL AND out_at > in_at)) AND minutes_worked >= 0 AND minutes_late >= 0 AND minutes_over >= 0)');
            DB::statement("ALTER TABLE hr_attendance_changes ADD CONSTRAINT hr_attendance_changes_way_check CHECK (way IN ('sheet', 'day', 'self_in', 'self_out'))");
            DB::statement("ALTER TABLE hr_months ADD CONSTRAINT hr_months_month_check CHECK (month ~ '^20[0-9]{2}-(0[1-9]|1[0-2])$' AND (closed_at IS NULL OR totals IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_months');
        Schema::dropIfExists('hr_attendance_changes');
        Schema::dropIfExists('hr_attendances');
    }
};
