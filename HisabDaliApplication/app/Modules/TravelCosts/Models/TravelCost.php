<?php

namespace App\Modules\TravelCosts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Modules\TravelPackages\Models\TravelGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M44.05 One cost of a group: it counts while its voucher (TB) stands. Written only by Support\Costs. Added by hand (batch 28). */
class TravelCost extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Tickets and transport, hotels and food, everything else. */
    public const KINDS = ['tickets', 'stay', 'other'];

    protected $table = 'travel_costs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['people' => 'integer', 'each_paisa' => 'integer', 'total_paisa' => 'integer', 'spent_on' => 'date:Y-m-d'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TravelGroup::class, 'group_id')->withoutGlobalScope('business');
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

    /** Also those taken back. */
    public function backs(): HasMany
    {
        return $this->hasMany(TravelCostBack::class, 'cost_id')->withoutGlobalScope('business')->orderBy('day')->orderBy('created_at');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereHas('voucher', fn ($q) => $q->withoutGlobalScope('business')->where('status', Voucher::POSTED));
    }

    public function stands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('travel_costs.kinds.'.$this->kind, [], $locale);
    }

    /** What came back, what is lost and what of this cost is still a cost. Load voucher and backs.voucher for lists. @return array{back: int, lost: int, open: int} */
    public function sums(): array
    {
        $sum = ['back' => 0, 'lost' => $this->account === '5964' ? $this->total_paisa : 0, 'open' => $this->account === '5964' ? 0 : $this->total_paisa];

        foreach ($this->backs->filter(fn (TravelCostBack $b) => $b->stands()) as $back) {
            $sum['back'] += $back->back_paisa;
            $back->account === '5964' ? $sum['lost'] -= $back->back_paisa : $sum['open'] -= $back->back_paisa + $back->lost_paisa;
            $sum['lost'] += $back->lost_paisa;
        }

        return $this->stands() ? $sum : ['back' => 0, 'lost' => 0, 'open' => 0];
    }

    public function auditType(): string
    {
        return 'travel_cost';
    }

    public function auditLabel(): string
    {
        return $this->kindLabel('bn');
    }
}
