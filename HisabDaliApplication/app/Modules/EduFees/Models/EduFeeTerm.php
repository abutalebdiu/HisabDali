<?php

namespace App\Modules\EduFees\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\EduStudents\Models\EduStudent;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M73.02 Agreed for one student: he takes a fee that is not for all, or pays less of one. Written by Support\Terms only. Added by hand (batch 43). */
class EduFeeTerm extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const TAKES = 'takes';

    public const DISCOUNT = 'discount';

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

    /** Does it count in this month (its first day)? */
    public function covers(string $month): bool
    {
        return $this->dropped_at === null && $this->from_month->toDateString() <= $month && ($this->until_month === null || $this->until_month->toDateString() >= $month);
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
