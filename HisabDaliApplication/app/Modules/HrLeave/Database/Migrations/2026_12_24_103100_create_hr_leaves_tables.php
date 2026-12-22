<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M79.03 Leave: what was asked for and decided, the days it covers (counted
 * in half days, never in broken numbers) and days given or taken by hand.
 * Written only by App\Modules\HrLeave\Support\Leaves and LeaveBalances.
 * The marks in the attendance stay AttendanceWriter's; its history gets the
 * way "leave". Added by hand (batch 19).
 */
return new class extends Migration
{
    private const WAYS = ['sheet', 'day', 'self_in', 'self_out'];

    public function up(): void
    {
        Schema::create('hr_leaves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            $table->foreignUuid('hr_leave_kind_id')->constrained('hr_leave_kinds');
            // L-0001 in this business.
            $table->string('number', 20);
            // asked, approved, refused, withdrawn (by the employee), cancelled (after approval).
            $table->string('state', 10);
            $table->date('from_day');
            $table->date('to_day');
            // Half a day: before or after the break.
            $table->string('half_part', 6)->nullable();
            // Half days it takes, as worked out when it was asked for or approved.
            $table->integer('halves');
            // Encrypted (App\Support\Security\EncryptsSensitive): why somebody is away can be a private matter.
            $table->text('reason_enc')->nullable();
            // A file on the private disk, encrypted.
            $table->string('paper_path', 200)->nullable();
            // The employee's own login, or the office for them.
            $table->boolean('by_self')->default(false);
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 200)->nullable();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'number']);
            $table->index(['business_id', 'state', 'from_day']);
            $table->index(['employee_id', 'from_day']);
        });

        Schema::create('hr_leave_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('hr_leave_id')->constrained('hr_leaves')->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            $table->foreignUuid('hr_leave_kind_id')->constrained('hr_leave_kinds');
            $table->date('day');
            // 1 = half a day, 2 = the whole day.
            $table->smallInteger('halves');
            // With or without pay, as the kind was when it was approved.
            $table->boolean('paid');
            // What the attendance said before, to put back when the leave is taken back.
            $table->string('was_mark', 10)->nullable();
            $table->boolean('live')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'day']);
            $table->index('hr_leave_id');
        });

        Schema::create('hr_leave_adjusts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees');
            $table->foreignUuid('hr_leave_kind_id')->constrained('hr_leave_kinds');
            $table->smallInteger('year');
            // More (plus) or fewer (minus) half days.
            $table->integer('halves');
            $table->string('reason', 200);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['employee_id', 'hr_leave_kind_id', 'year']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE hr_leaves ADD CONSTRAINT hr_leaves_state_check CHECK (state IN ('asked', 'approved', 'refused', 'withdrawn', 'cancelled'))");
            DB::statement("ALTER TABLE hr_leaves ADD CONSTRAINT hr_leaves_days_check CHECK (to_day >= from_day AND halves > 0 AND (half_part IS NULL OR (half_part IN ('first', 'second') AND from_day = to_day AND halves = 1)))");
            DB::statement('ALTER TABLE hr_leave_days ADD CONSTRAINT hr_leave_days_halves_check CHECK (halves IN (1, 2))');
            // One leave on one day, whatever happens at the same moment.
            DB::statement('CREATE UNIQUE INDEX hr_leave_days_one_live ON hr_leave_days (employee_id, day) WHERE live');
            DB::statement('ALTER TABLE hr_leave_adjusts ADD CONSTRAINT hr_leave_adjusts_halves_check CHECK (halves <> 0)');
            $this->ways([...self::WAYS, 'leave']);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::table('hr_attendance_changes')->where('way', 'leave')->update(['way' => 'day']);
            $this->ways(self::WAYS);
        }

        Schema::dropIfExists('hr_leave_adjusts');
        Schema::dropIfExists('hr_leave_days');
        Schema::dropIfExists('hr_leaves');
    }

    /** @param list<string> $ways */
    private function ways(array $ways): void
    {
        DB::statement('ALTER TABLE hr_attendance_changes DROP CONSTRAINT IF EXISTS hr_attendance_changes_way_check');
        DB::statement("ALTER TABLE hr_attendance_changes ADD CONSTRAINT hr_attendance_changes_way_check CHECK (way IN ('".implode("', '", $ways)."'))");
    }
};
