<?php

namespace App\Modules\GarageMechanics\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.04 What the owner gives his mechanics from a day on: a percent of the labour, a fixed sum for one work, or nothing. Written by App\Modules\GarageMechanics\Support\Rules only. Added by hand (batch 47). */
class GarageCommissionRule extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PERCENT = 'percent';

    public const FIXED = 'fixed';

    public const NONE = 'none';

    public const BASES = [self::PERCENT, self::FIXED, self::NONE];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['permyriad' => 'integer', 'each_paisa' => 'integer', 'free_counts' => 'boolean', 'starts_on' => 'date:Y-m-d'];
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(GarageMechanic::class, 'mechanic_id')->withoutGlobalScope('business');
    }

    /** "মজুরির ১২.৫%" */
    public function text(): string
    {
        return (string) match ($this->basis) {
            self::PERCENT => __('garage_commission.rule.percent', ['n' => Display::digits(rtrim(rtrim(number_format($this->permyriad / 100, 2, '.', ''), '0'), '.'))]),
            self::FIXED => __('garage_commission.rule.fixed'.($this->free_counts ? '_free' : ''), ['sum' => Money::show((int) $this->each_paisa)]),
            default => __('garage_commission.rule.none'),
        };
    }

    /** No figure: that is private. */
    public function auditLabel(): string
    {
        return (string) ($this->mechanic?->name ?? __('garage_commission.everybody', [], 'bn'));
    }
}
