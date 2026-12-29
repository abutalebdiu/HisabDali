<?php

namespace App\Modules\EduStudents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\Parties\Models\Party;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M73.01, M74.02 A student, mostly a child. The name is encrypted and only
 * for pages behind student.view and for papers: label(). Everywhere else
 * (books, change log, SMS, notices, file names) it is plain(). Added by hand
 * (batch 43); written by Support\Students only.
 *
 * @property ?string $name
 */
class EduStudent extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    public const RELATIONS = ['father', 'mother', 'guardian', 'self'];

    /** Why somebody left: a fixed list, no free words. */
    public const LEFT = ['finished', 'moved', 'fees', 'other'];

    protected $table = 'edu_students';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'admitted_on' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d', 'wiped_at' => 'datetime'];
    }

    /** The guardian (or the grown-up student himself at a coaching centre). */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function enrolments(): HasMany
    {
        return $this->hasMany(EduEnrolment::class, 'student_id')->withoutGlobalScope('business')->orderByDesc('from_on')->orderByDesc('created_at');
    }

    /** Where he is now: one class, or the batches of a coaching centre. */
    public function current(): HasMany
    {
        return $this->hasMany(EduEnrolment::class, 'student_id')->withoutGlobalScope('business')->whereNull('until_on')->orderBy('from_on')->orderBy('id')->with('group');
    }

    public function isHere(): bool
    {
        return $this->left_on === null;
    }

    /** Written, but the first day is still to come. */
    public function isComing(): bool
    {
        return $this->isHere() && $this->admitted_on->toDateString() > EduSettings::today();
    }

    /** The name, for whoever may see students; "প্রাক্তন ছাত্র নং ১২" once it is taken off. */
    public function label(?string $locale = null): string
    {
        return filled($this->name) ? (string) $this->name : (string) __('edu_students.former_no', ['n' => EduSettings::num($this->number, $locale)], $locale);
    }

    /** "ক্লাস পঞ্চম (ক), রোল ১২" or "ছাত্র নং ১২": never a name. Load "current.group" for lists. */
    public function plain(?string $locale = null): string
    {
        $with = $this->current->first(fn (EduEnrolment $e) => $e->roll !== null);

        return $with === null ? (string) __('edu_students.student_no', ['n' => EduSettings::num($this->number, $locale)], $locale) : $with->plain($locale);
    }

    public function auditType(): string
    {
        return 'edu_student';
    }

    /** Never the name: the number is enough to find him. */
    public function auditLabel(): string
    {
        return (string) __('edu_students.student_no', ['n' => EduSettings::num($this->number, 'bn')], 'bn');
    }
}
