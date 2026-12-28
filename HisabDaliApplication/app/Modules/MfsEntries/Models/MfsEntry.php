<?php

namespace App\Modules\MfsEntries\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\MfsFloats\Models\MfsFloat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M65.02 One cash in, cash out or recharge of an agent, or the total of many.
 * Nothing of a customer is in it. Written only by Entries. Added by hand
 * (batch 39).
 */
class MfsEntry extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const IN = 'in';

    public const OUT = 'out';

    public const RECHARGE = 'recharge';

    public const KINDS = [self::IN, self::OUT, self::RECHARGE];

    protected $table = 'mfs_entries';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'taken_paisa' => 'integer', 'n' => 'integer', 'commission_paisa' => 'integer', 'day' => 'date:Y-m-d', 'entered_at' => 'datetime', 'undone_at' => 'datetime'];
    }

    public function float(): BelongsTo
    {
        return $this->belongsTo(MfsFloat::class, 'float_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Those that count. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('undone_at');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    /** What the drawer got: what the customer paid. */
    public function takenPaisa(): int
    {
        return (int) ($this->taken_paisa ?? $this->amount_paisa);
    }

    public function auditType(): string
    {
        return 'mfs_entry';
    }

    public function auditLabel(): string
    {
        return (string) __('mfs_entries.kinds.'.$this->kind, [], 'bn');
    }
}
