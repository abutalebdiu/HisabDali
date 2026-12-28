<?php

namespace App\Modules\MfsRecharges\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\MfsFloats\Models\MfsFloat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M65.04 Recharge balance that was bought, with its voucher recharge_load; it stands as long as the voucher does. Written by Support\Loads. Added by hand (batch 39). */
class RechargeLoad extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['paid_paisa' => 'integer', 'got_paisa' => 'integer', 'day' => 'date:Y-m-d'];
    }

    public function float(): BelongsTo
    {
        return $this->belongsTo(MfsFloat::class, 'float_id')->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereHas('voucher', fn ($q) => $q->withoutGlobalScope('business')->where('status', Voucher::POSTED));
    }

    public function stands(): bool
    {
        return $this->voucher?->status === Voucher::POSTED;
    }

    /** What came on top of what was paid. */
    public function top(): int
    {
        return $this->got_paisa - $this->paid_paisa;
    }

    public function auditType(): string
    {
        return 'recharge_load';
    }

    public function auditLabel(): string
    {
        return $this->float?->name.', '.$this->day->format('d-m-Y');
    }
}
