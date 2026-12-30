<?php

namespace App\Modules\LivestockBooks\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M30.02 One buying, selling, eating at home or giving away of animals, fish, milk, eggs. Written only by Trades. Added by hand (batch 25). */
class LivestockTrade extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const BUY = 'buy';

    public const SALE = 'sale';

    public const HOME = 'home';

    public const GIVE = 'give';

    public const KINDS = [self::BUY, self::SALE, self::HOME, self::GIVE];

    /** What an arotdar takes off beside his commission (batch 47). */
    public const KEPT = ['ice', 'labour', 'toll', 'carriage', 'other'];

    protected $table = 'livestock_trades';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'wait_until' => 'date:Y-m-d', 'undone_at' => 'datetime', 'total_paisa' => 'integer', 'commission_paisa' => 'integer', 'transport_paisa' => 'integer', 'toll_paisa' => 'integer', 'broker_paisa' => 'integer', 'kept_paisa' => 'integer'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(LivestockTradeLine::class)->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function unitRow(): BelongsTo
    {
        return $this->belongsTo(LivestockUnit::class, 'livestock_unit_id')->withoutGlobalScope('business');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(LivestockBatch::class, 'livestock_batch_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('livestock_trades.undone_at');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    public function auditType(): string
    {
        return 'livestock_trade';
    }

    public function auditLabel(): string
    {
        return (string) __('livestock_books.trades.'.$this->kind).' '.$this->done_on?->toDateString();
    }
}
