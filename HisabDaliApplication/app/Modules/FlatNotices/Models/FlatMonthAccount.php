<?php

namespace App\Modules\FlatNotices\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\MosquePublic\Support\Months;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M50.05 One version of the account of a month for every member. Written by Support\MonthAccounts only. Added by hand (batch 31). */
class FlatMonthAccount extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PUBLISHED = 'published';

    /** A newer version of the same month was published. */
    public const REPLACED = 'replaced';

    public const WITHDRAWN = 'withdrawn';

    protected $table = 'flat_month_accounts';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d', 'version' => 'integer', 'figures' => 'array', 'owing' => 'array', 'show_flats' => 'boolean', 'published_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** "2026-11". */
    public function ym(): string
    {
        return $this->month->format('Y-m');
    }

    /** "নভেম্বর ২০২৬". */
    public function monthLabel(?string $locale = null): string
    {
        return Months::label($this->ym(), $locale);
    }

    public function isPublished(): bool
    {
        return $this->state === self::PUBLISHED;
    }

    public function stateLabel(): string
    {
        return (string) __('flat_notices.account.states.'.$this->state);
    }

    public function auditType(): string
    {
        return 'flat_month_account';
    }

    public function auditLabel(): string
    {
        return $this->monthLabel('bn');
    }
}
