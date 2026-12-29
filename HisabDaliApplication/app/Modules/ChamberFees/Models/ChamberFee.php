<?php

namespace App\Modules\ChamberFees\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M76.02 The fee of one visit, or a visit nothing was taken for. Who it was stands nowhere here. Written by Support\VisitFees only. Added by hand (batch 44). */
class ChamberFee extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Why less was taken: a fixed list, no words of anybody. */
    public const WHY = ['poor', 'known', 'colleague', 'other'];

    protected $table = 'chamber_fees';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'day' => 'date:Y-m-d', 'gross_paisa' => 'integer', 'less_paisa' => 'integer', 'paid_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(ChamberSerial::class, 'serial_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('chamber_fees.undone_at');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    /** "রসিদ ১২". */
    public function receiptLabel(?string $locale = null): string
    {
        return (string) __('chamber_fees.receipt.number', ['n' => ChamberSettings::num($this->number, $locale)], $locale);
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('chamber_fee_rates.options.kind.'.$this->kind, [], $locale);
    }

    public function auditType(): string
    {
        return 'chamber_fee';
    }

    public function auditLabel(): string
    {
        return $this->receiptLabel('bn');
    }
}
