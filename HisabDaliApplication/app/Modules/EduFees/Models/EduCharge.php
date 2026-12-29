<?php

namespace App\Modules\EduFees\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\FlatCharges\Support\Rates as Months;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M73.02, M74.02 One thing asked of a student. What is paid of it is read from the receipts. Written by Support\Charges and Support\Receipts only. Added by hand (batch 43). */
class EduCharge extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Why something was let off, and why a sum was changed: fixed lists, no free words. */
    public const LET_OFF = ['special', 'small', 'old', 'left', 'other'];

    public const CHANGED = ['part_month', 'agreed', 'wrong', 'other'];

    /** Not asked any more: he moved or left; the office took it back; a month ahead whose receipt was taken back; he does not take the fee any more. */
    public const LEFT = 'left';

    public const BACK = 'back';

    public const AHEAD = 'ahead';

    public const ENDED = 'ended';

    protected $table = 'edu_charges';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'gross_paisa' => 'integer', 'discount_paisa' => 'integer', 'let_off_paisa' => 'integer', 'voided_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(EduStudent::class, 'student_id')->withoutGlobalScope('business');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(EduGroup::class, 'group_id')->withoutGlobalScope('business');
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(EduFeeHead::class, 'head_id')->withoutGlobalScope('business');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('edu_charges.voided_at');
    }

    /** What is to be paid of it in all. */
    public function net(): int
    {
        return $this->gross_paisa - $this->discount_paisa - $this->let_off_paisa;
    }

    /** "মাসিক বেতন, জানুয়ারি ২০২৭" */
    public function label(?string $locale = null): string
    {
        return self::words($this->head_id === null ? null : (string) $this->title, $this->month?->toDateString(), $locale);
    }

    public static function words(?string $title, ?string $month, ?string $locale = null): string
    {
        return ($title ?? (string) __('edu_fees.opening', [], $locale)).($month === null ? '' : ', '.Months::month($month, $locale));
    }
}
