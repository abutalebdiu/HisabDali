<?php

namespace App\Modules\EduFees\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\EduStudents\Models\EduStudent;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M73.02, M75.02 Agreed for one student: he takes a fee that is not for all, pays less of one, or pays a sum of his own at one place (a tutor). Written by Support\Terms only. Added by hand (batch 43). */
class EduFeeTerm extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const TAKES = 'takes';

    public const DISCOUNT = 'discount';

    /** Batch 44 (M75.02): instead of what the place pays, more or less; 0 = nothing in these months. */
    public const OWN = 'own';

    /** Why an own sum is 0: no lessons in that month (EduTutor\Support\Tuitions::pause). Without it 0 only says that nothing is asked. */
    public const PAUSE = 'pause';

    /** Why an own sum is for one month alone: a part of the first month. A lasting one that ended after its first month is none. */
    public const PART = 'part';

    /** Why a discount: a fixed list, no free words. */
    public const WHY = ['siblings', 'merit', 'special', 'staff', 'other'];

    protected $table = 'edu_fee_terms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['percent' => 'integer', 'amount_paisa' => 'integer', 'from_month' => 'date:Y-m-d', 'until_month' => 'date:Y-m-d', 'dropped_at' => 'datetime'];
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(EduFeeHead::class, 'head_id')->withoutGlobalScope('business');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(EduStudent::class, 'student_id')->withoutGlobalScope('business');
    }

    /** Does it count at this place? */
    public function at(?string $groupId): bool
    {
        return $this->group_id === null || (string) $this->group_id === (string) $groupId;
    }

    /** Does it count in this month (its first day)? */
    public function covers(string $month): bool
    {
        return $this->dropped_at === null && $this->from_month->toDateString() <= $month && ($this->until_month === null || $this->until_month->toDateString() >= $month);
    }

    /** Is it an own sum written for one month alone (a part of a month, a pause)? It stands beside the lasting one and goes before it. */
    public function alone(): bool
    {
        return $this->kind === self::OWN && $this->why !== null;
    }

    /** What it takes off a sum. */
    public function off(int $gross): int
    {
        return $this->kind !== self::DISCOUNT ? 0 : min($gross, $this->percent !== null ? (int) round($gross * $this->percent / 100) : (int) $this->amount_paisa);
    }

    /** "১০%" or "৳২০০" */
    public function sumLabel(): string
    {
        return $this->percent !== null ? Display::number($this->percent).'%' : SheetList::sum((int) $this->amount_paisa);
    }
}
