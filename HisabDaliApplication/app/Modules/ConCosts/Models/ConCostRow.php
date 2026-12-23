<?php

namespace App\Modules\ConCosts\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\ConProjects\Models\ConProject;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M45.02 Which machine or vehicle worked on a site, how long and at what rate, beside the expense voucher; without a voucher it is a day of an own machine. Written only by Support\Costs. Added by hand (batch 28). */
class ConCostRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'con_cost_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'qty' => 'decimal:2', 'rate_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    /** Rows that stand: the voucher says itself whether it was reversed. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('con_cost_rows.undone_at')->where(fn (Builder $q) => $q->whereNull('con_cost_rows.voucher_id')->orWhereHas('voucher', fn ($v) => $v->where('status', Voucher::POSTED)));
    }

    /** "এক্সকাভেটর" or "PL-003 আমাদের মিক্সার". */
    public function machineLabel(): string
    {
        return implode(' · ', array_filter([$this->asset?->label(), $this->machine])) ?: (string) __('con_costs.machines.unnamed');
    }

    /** "৮ ঘণ্টা", null when nothing was written. */
    public function timeText(): ?string
    {
        return $this->qty === null ? null : (string) __('con_costs.per_n.'.($this->per ?? 'day'), ['n' => Display::quantity($this->qty)]);
    }

    public function auditType(): string
    {
        return 'con_cost_row';
    }

    public function auditLabel(): string
    {
        return $this->machineLabel();
    }
}
