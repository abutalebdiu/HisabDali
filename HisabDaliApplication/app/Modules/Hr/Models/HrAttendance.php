<?php

namespace App\Modules\Hr\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M79.02 One employee on one day. The day is the one the shift began, so a
 * night shift stands on its first day. Written only by AttendanceWriter.
 * Added by hand (batch 18).
 */
class HrAttendance extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** present, late and half came to work; off = weekly day off or holiday. */
    public const MARKS = ['present', 'late', 'half', 'absent', 'leave', 'off'];

    public const CAME = ['present', 'late', 'half'];

    /** What the history of a change keeps. */
    public const TRACKED = ['mark', 'in_at', 'out_at', 'note'];

    protected $table = 'hr_attendances';

    protected $guarded = ['*'];

    protected $attributes = ['by_hand' => true, 'grace_minutes' => 0, 'minutes_worked' => 0, 'minutes_late' => 0, 'minutes_over' => 0, 'self_in' => false, 'self_out' => false];

    protected function casts(): array
    {
        return [
            'day' => 'date:Y-m-d', 'by_hand' => 'boolean', 'shift_starts_at' => 'datetime', 'shift_ends_at' => 'datetime', 'in_at' => 'datetime', 'out_at' => 'datetime',
            'grace_minutes' => 'integer', 'minutes_worked' => 'integer', 'minutes_late' => 'integer', 'minutes_over' => 'integer', 'self_in' => 'boolean', 'self_out' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    public function history(): HasMany
    {
        return $this->hasMany(HrAttendanceChange::class)->withoutGlobalScope('business')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function came(): bool
    {
        return in_array($this->mark, self::CAME, true);
    }

    /** In, but not out yet. */
    public function isOpen(): bool
    {
        return $this->in_at !== null && $this->out_at === null;
    }

    public function auditType(): string
    {
        return 'hr_attendance';
    }
}
