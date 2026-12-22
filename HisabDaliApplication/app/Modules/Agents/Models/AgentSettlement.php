<?php

namespace App\Modules\Agents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\CodRemits\Models\CodRemit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M19.07 Money that changes hands between an agent and a seller: said by one, confirmed by the other. Written only by AgentMoney. Added by hand (batch 17). */
class AgentSettlement extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** The agent gives the seller what buyers paid. */
    public const CASH = 'cash';

    /** The seller pays the agent's fees. */
    public const FEE = 'fee';

    public const WAITING = 'waiting';

    public const CONFIRMED = 'confirmed';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const TAKEN_BACK = 'taken_back';

    public const WAYS = ['cash', 'bkash', 'nagad', 'rocket', 'bank'];

    protected $table = 'agent_settlements';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::WAITING];

    protected function casts(): array
    {
        return ['cash_paisa' => 'integer', 'fee_paisa' => 'integer', 'said_paisa' => 'integer', 'came_paisa' => 'integer', 'paid_on' => 'date:Y-m-d', 'answered_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AgentSettlementLine::class)->withoutGlobalScope('business')->orderBy('id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(DeliveryAgent::class, 'delivery_agent_id');
    }

    public function remit(): BelongsTo
    {
        return $this->belongsTo(CodRemit::class, 'cod_remit_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function isWaiting(): bool
    {
        return $this->state === self::WAITING;
    }

    /** What the other side says is missing. */
    public function shortPaisa(): int
    {
        return $this->came_paisa === null ? 0 : max(0, $this->said_paisa - $this->came_paisa);
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('agent_money.states.'.$this->kind.'.'.$this->state, [], $locale);
    }

    public function auditType(): string
    {
        return 'agent_settlement';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
