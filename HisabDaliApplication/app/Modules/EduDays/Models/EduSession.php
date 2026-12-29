<?php

namespace App\Modules\EduDays\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M74.03, M75.03 One lesson of a batch (or at one place of a tutor) on one day: it was held or it was not. Added by hand (batch 44); written by Support\Sessions only. */
class EduSession extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const HELD = 'held';

    public const MISSED = 'missed';

    /** Why a lesson was not: a fixed list, no free words. */
    public const WHY = ['teacher', 'student', 'holiday', 'other'];

    protected $table = 'edu_sessions';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'extra' => 'boolean', 'taken_at' => 'datetime'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(EduGroup::class, 'group_id')->withoutGlobalScope('business');
    }

    /** Who really taught. */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id')->withoutGlobalScope('business');
    }

    public function presences(): HasMany
    {
        return $this->hasMany(EduPresence::class, 'session_id')->withoutGlobalScope('business');
    }

    public function isHeld(): bool
    {
        return $this->state === self::HELD;
    }

    /** How long, by the clock; 0 when no time was written. */
    public function minutes(): int
    {
        return self::length((string) $this->from_time, (string) $this->until_time);
    }

    public static function length(string $from, string $until): int
    {
        if ($from === '' || $until === '') {
            return 0;
        }

        [$a, $b] = [explode(':', $from), explode(':', $until)];

        return max(0, ((int) $b[0] * 60 + (int) $b[1]) - ((int) $a[0] * 60 + (int) $a[1]));
    }

    public function auditType(): string
    {
        return 'edu_session';
    }

    /** Batch and day, nobody's name. */
    public function auditLabel(): string
    {
        return ($this->house === 'tutor' ? '' : $this->group?->label().', ').Display::date($this->day);
    }
}
