<?php

namespace App\Modules\MfsDays\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Cashbook\Models\CashCount;
use App\Modules\MfsFloats\Models\MfsFloat;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M65.02 One float (or the drawer, float_id null) of a matched day: what should be there and what was found. Added by hand (batch 39). */
class MfsDayLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mfs_day_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['should_paisa' => 'integer', 'found_paisa' => 'integer', 'difference_paisa' => 'integer'];
    }

    public function matchedDay(): BelongsTo
    {
        return $this->belongsTo(MfsDay::class, 'mfs_day_id')->withoutGlobalScope('business');
    }

    public function float(): BelongsTo
    {
        return $this->belongsTo(MfsFloat::class, 'float_id')->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function cashCount(): BelongsTo
    {
        return $this->belongsTo(CashCount::class, 'cash_count_id')->withoutGlobalScope('business');
    }

    /** Whether the difference stands in the books. Load cashCount.voucher first for a list. */
    public function isWritten(): bool
    {
        return $this->difference_paisa !== 0 && $this->cashCount?->voucher?->isPosted() === true;
    }
}
