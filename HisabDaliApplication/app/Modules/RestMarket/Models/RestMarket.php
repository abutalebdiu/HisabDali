<?php

namespace App\Modules\RestMarket\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M82.04 One market of a restaurant: which purchase and which expense belong together. Written only by Support\Markets. Added by hand (batch 46). */
class RestMarket extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    /** The purchase of what went into the stock. */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'purchase_id')->withoutGlobalScope('business');
    }

    /** The expense of small things that are not kept in the stock. */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'expense_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Not taken back: its vouchers go together, so one of them says it. */
    public function stands(): bool
    {
        return (bool) ($this->purchase ?? $this->expense)?->isPosted();
    }

    public function scopeStanding(Builder $q): Builder
    {
        return $q->whereExists(fn ($v) => $v->selectRaw('1')->from('vouchers as mv')->whereRaw('mv.id = coalesce(rest_markets.purchase_id, rest_markets.expense_id)')->where('mv.status', Voucher::POSTED));
    }

    /** What was paid or is to be paid for all of it, in paisa. */
    public function total(): int
    {
        return (int) $this->purchase?->total_paisa + (int) $this->expense?->total_paisa;
    }

    public function owed(): int
    {
        return $this->total() - (int) $this->purchase?->paid_paisa - (int) $this->expense?->paid_paisa;
    }
}
