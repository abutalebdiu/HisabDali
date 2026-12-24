<?php

namespace App\Modules\CoopMembers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M49.01 One line of the register of shares; it stands while its voucher stands. Written by Support\Shares only. Added by hand (batch 30). */
class CoopShareMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const BUY = 'buy';

    public const OLD = 'old';

    public const HAND_OUT = 'hand_out';

    public const HAND_IN = 'hand_in';

    public const BACK = 'back';

    protected $table = 'coop_share_moves';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d', 'approved_on' => 'date:Y-m-d', 'count' => 'integer', 'price_paisa' => 'integer', 'value_paisa' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function other(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'other_party_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Only those whose voucher was not taken back. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'coop_share_moves.voucher_id')->where('vouchers.status', Voucher::POSTED));
    }

    public function stands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }
}
