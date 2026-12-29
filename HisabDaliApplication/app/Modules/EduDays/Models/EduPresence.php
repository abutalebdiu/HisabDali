<?php

namespace App\Modules\EduDays\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\EduStudents\Models\EduStudent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M74.03 Did a student come to a lesson. Personal data of a child: only for who may see the attendance, gone with his name. Added by hand (batch 44); written by Support\Sessions only. */
class EduPresence extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PRESENT = 'present';

    public const LATE = 'late';

    public const ABSENT = 'absent';

    /** Said before. Why is not asked. */
    public const TOLD = 'told';

    public const STATES = [self::PRESENT, self::LATE, self::ABSENT, self::TOLD];

    /** He was there. */
    public const CAME = [self::PRESENT, self::LATE];

    protected $table = 'edu_presences';

    protected $guarded = ['*'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(EduSession::class, 'session_id')->withoutGlobalScope('business');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(EduStudent::class, 'student_id')->withoutGlobalScope('business');
    }

    public function came(): bool
    {
        return in_array($this->state, self::CAME, true);
    }
}
