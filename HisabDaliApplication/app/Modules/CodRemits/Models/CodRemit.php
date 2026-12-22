<?php

namespace App\Modules\CodRemits\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M18.07 One handing over of money by a carrier; written only by CodRemits. Added by hand (batch 16). */
class CodRemit extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DRAFT = 'draft';

    public const CONFIRMED = 'confirmed';

    public const TAKEN_BACK = 'taken_back';

    protected $table = 'cod_remits';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DRAFT, 'other_charge_paisa' => 0, 'came_paisa' => 0];

    protected function casts(): array
    {
        return ['remitted_on' => 'date:Y-m-d', 'other_charge_paisa' => 'integer', 'came_paisa' => 'integer', 'left_out' => 'array', 'confirmed_at' => 'datetime', 'taken_back_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CodRemitLine::class)->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function chargeVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'charge_voucher_id')->withoutGlobalScope('business');
    }

    public function extraVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'extra_voucher_id')->withoutGlobalScope('business');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function isDraft(): bool
    {
        return $this->state === self::DRAFT;
    }

    public function holderText(): string
    {
        return $this->holder_name ?: (string) __('cod_remit.kinds.'.$this->carrier_kind);
    }

    public function stateLabel(): string
    {
        return (string) __('cod_remit.states.'.$this->state);
    }

    /** @return array{expected: int, handed: int, charge: int, short: int, extra: int, net: int} */
    public function sums(): array
    {
        $charge = (int) $this->lines->sum('charge_paisa') + $this->other_charge_paisa;
        $handed = (int) $this->lines->sum('handed_paisa');

        return [
            'expected' => (int) $this->lines->sum('expected_paisa'), 'handed' => $handed, 'charge' => $charge,
            'short' => (int) $this->lines->sum(fn (CodRemitLine $l) => $l->shortPaisa()), 'extra' => (int) $this->lines->sum(fn (CodRemitLine $l) => $l->extraPaisa()), 'net' => $handed - $charge,
        ];
    }

    public function auditType(): string
    {
        return 'cod_remit';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
