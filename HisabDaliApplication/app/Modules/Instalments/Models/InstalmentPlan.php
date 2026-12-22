<?php

namespace App\Modules\Instalments\Models;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Schedule;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Support\Sync\HasClientId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M13.10 One thing bought in instalments: the asset, the seller, the price
 * and the terms. Written only by Support\Instalments; what is owed and paid
 * is read from the ledger (Support\InstalmentMoney). Added by hand (batch 21).
 */
class InstalmentPlan extends Model
{
    use BelongsToBusiness;
    use HasClientId;
    use HasUuids;

    public const ACTIVE = 'active';

    public const SETTLED = 'settled';

    public const CANCELLED = 'cancelled';

    protected $table = 'instalment_plans';

    protected $guarded = ['id'];

    protected $attributes = [
        'state' => self::ACTIVE,
        'down_paisa' => 0,
        'charge_paisa' => 0,
        'rebate_paisa' => 0,
        'is_opening' => false,
        'filled_asset' => false,
        'every' => 1,
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'bought_on' => 'date:Y-m-d',
            'opening_on' => 'date:Y-m-d',
            'first_due_on' => 'date:Y-m-d',
            'ended_on' => 'date:Y-m-d',
            'is_opening' => 'boolean',
            'filled_asset' => 'boolean',
            'price_paisa' => 'integer',
            'down_paisa' => 'integer',
            'charge_paisa' => 'integer',
            'rebate_paisa' => 'integer',
            'every' => 'integer',
            'count' => 'integer',
            'remind_before_days' => 'integer',
            'version' => 'integer',
        ];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class)->withoutGlobalScope('business');
    }

    public function firstVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'first_voucher_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(InstalmentRow::class, 'plan_id')->withoutGlobalScope('business')->orderBy('no');
    }

    public function termChanges(): HasMany
    {
        return $this->hasMany(InstalmentChange::class, 'plan_id')->withoutGlobalScope('business')->latest('created_at');
    }

    public function isActive(): bool
    {
        return $this->state === self::ACTIVE;
    }

    public function isSettled(): bool
    {
        return $this->state === self::SETTLED;
    }

    public function isCancelled(): bool
    {
        return $this->state === self::CANCELLED;
    }

    /** Price that is paid later, without interest. */
    public function financed(): int
    {
        return $this->price_paisa - $this->down_paisa;
    }

    /** The day the books know the plan from: no instalment can be paid before it. */
    public function booksFrom(): string
    {
        return ($this->is_opening && $this->opening_on ? $this->opening_on : $this->bought_on)->toDateString();
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('state'), self::ACTIVE);
    }

    public function auditType(): string
    {
        return 'instalment_plan';
    }

    public function auditLabel(): string
    {
        return $this->code.' · '.($this->asset?->name ?? '');
    }
}
