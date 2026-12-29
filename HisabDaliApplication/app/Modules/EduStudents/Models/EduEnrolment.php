<?php

namespace App\Modules\EduStudents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\EduStudents\Support\EduSettings;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M73.01, M74.02 A student in a class or a batch from a day to a day. Added by hand (batch 43); written by Support\Students only. */
class EduEnrolment extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'edu_enrolments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'roll' => 'integer', 'from_on' => 'date:Y-m-d', 'until_on' => 'date:Y-m-d'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(EduStudent::class, 'student_id')->withoutGlobalScope('business');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(EduGroup::class, 'group_id')->withoutGlobalScope('business');
    }

    /** Changed on the very first day: he never was there. */
    public function isEmpty(): bool
    {
        return $this->until_on !== null && $this->until_on->toDateString() < $this->from_on->toDateString();
    }

    /** "ক্লাস পঞ্চম (ক), রোল ১২"; without a roll only the class. Never a name. */
    public function plain(?string $locale = null): string
    {
        $class = $this->group->spoken($locale);

        return $this->roll === null ? $class : (string) __('edu_students.class_roll', ['class' => $class, 'roll' => EduSettings::num($this->roll, $locale)], $locale);
    }
}
