<?php

namespace App\Modules\MfsCommissions\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M65.03 Commission that came later in one sum, with its voucher mfs_commission; it stands as long as the voucher does. Written by Support\Received. Added by hand (batch 39). */
class MfsCommission extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'came_on' => 'date:Y-m-d'];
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

    public function days(): string
    {
        return Display::date($this->from_on).($this->from_on->equalTo($this->to_on) ? '' : ' – '.Display::date($this->to_on));
    }

    public function auditType(): string
    {
        return 'mfs_commission';
    }

    public function auditLabel(): string
    {
        return $this->float?->name.', '.$this->came_on->format('d-m-Y');
    }
}
