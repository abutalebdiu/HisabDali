<?php

namespace App\Modules\DiagReagents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\DiagBills\Models\DiagBill;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M77.04 Reagents used for the tests of one bill, or written by hand. Written only by Support\Uses. Added by hand (batch 45). */
class ReagentUse extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ASK = 'ask';

    public const DONE = 'done';

    public const SHORT = 'short';

    public const SKIPPED = 'skipped';

    public const UNDONE = 'undone';

    /** Why without a bill: a fixed list. */
    public const WHY = ['opened', 'spoilt', 'control', 'other'];

    protected $table = 'diag_reagent_uses';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ReagentUseLine::class, 'use_id')->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(DiagBill::class, 'bill_id')->withoutGlobalScope('business');
    }

    /** Things of it still have to be taken out of the stock. */
    public function isOpen(): bool
    {
        return in_array($this->state, [self::ASK, self::SHORT], true);
    }

    /** "বিল ১২৩", or why it was used by hand. */
    public function label(?string $locale = null): string
    {
        return $this->bill !== null ? $this->bill->label($locale) : (string) __('diag_reagents.why_used.'.($this->why ?? 'other'), [], $locale);
    }

    public function auditType(): string
    {
        return 'diag_reagent_use';
    }

    public function auditLabel(): string
    {
        return $this->day->toDateString();
    }
}
