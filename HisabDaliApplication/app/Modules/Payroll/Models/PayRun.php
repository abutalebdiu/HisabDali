<?php

namespace App\Modules\Payroll\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Hr\Support\MonthClose;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M79.05 The salary of a month, or one bonus (M79.08). Written only by PayRuns.
 *
 *     draft ◀─▶ checked ─▶ approved ─▶ reversed;  draft or checked ─▶ dropped
 *
 * Added by hand (batch 19).
 */
class PayRun extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DRAFT = 'draft';

    public const CHECKED = 'checked';

    public const APPROVED = 'approved';

    public const REVERSED = 'reversed';

    public const DROPPED = 'dropped';

    public const LIVE = [self::DRAFT, self::CHECKED, self::APPROVED];

    protected $table = 'pay_runs';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DRAFT, 'version' => 1];

    protected function casts(): array
    {
        return [
            'version' => 'integer', 'people' => 'integer', 'gross_paisa' => 'integer', 'cut_paisa' => 'integer', 'kept_paisa' => 'integer', 'advance_paisa' => 'integer', 'net_paisa' => 'integer', 'entries' => 'integer',
            'entry_date' => 'date:Y-m-d', 'worked_at' => 'datetime', 'checked_at' => 'datetime', 'approved_at' => 'datetime', 'reversed_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayLine::class)->withoutGlobalScope('business')->orderBy('name')->orderBy('number');
    }

    public function handChanges(): HasMany
    {
        return $this->hasMany(PayChange::class)->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function bonus(): BelongsTo
    {
        return $this->belongsTo(PayBonus::class, 'pay_bonus_id')->withoutGlobalScope('business');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->state, [self::DRAFT, self::CHECKED], true);
    }

    public function isApproved(): bool
    {
        return $this->state === self::APPROVED;
    }

    /** "Salary 12-2026", or the name of the bonus. */
    public function title(?string $locale = null): string
    {
        return $this->kind === 'bonus' ? (string) $this->bonus?->getAttribute('name') : (string) __('payroll.salary_of', ['month' => $locale === null ? MonthClose::label($this->month) : self::monthIn($this->month, $locale)], $locale);
    }

    /** "১২-২০২৬" in Bangla, "12-2026" in English, whatever the page is in. */
    public static function monthIn(string $month, string $locale): string
    {
        $text = substr($month, 5, 2).'-'.substr($month, 0, 4);

        return $locale === 'bn' ? strtr($text, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']) : $text;
    }

    public function auditType(): string
    {
        return 'pay_run';
    }

    public function auditLabel(): string
    {
        return $this->title('bn');
    }
}
