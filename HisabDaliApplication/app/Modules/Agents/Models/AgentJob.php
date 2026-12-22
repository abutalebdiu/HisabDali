<?php

namespace App\Modules\Agents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M19.06 One order carried by an agent; written only by AgentJobs (its fee_state also by AgentMoney).
 *
 *     offered ─take─▶ taken ─goods given─▶ with_agent ─▶ delivered
 *        └▶ refused, late, withdrawn  └▶ given_up, late, withdrawn   └▶ returning ─▶ returned
 *
 * Added by hand (batch 17).
 */
class AgentJob extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OFFERED = 'offered';

    public const TAKEN = 'taken';

    public const WITH_AGENT = 'with_agent';

    /** On its way back to the seller. */
    public const RETURNING = 'returning';

    public const DELIVERED = 'delivered';

    public const RETURNED = 'returned';

    /** Everybody asked said no. */
    public const REFUSED = 'refused';

    /** Nobody answered in time, or the goods were not fetched in time. */
    public const LATE = 'late';

    public const WITHDRAWN = 'withdrawn';

    public const GIVEN_UP = 'given_up';

    public const OPEN = [self::OFFERED, self::TAKEN, self::WITH_AGENT, self::RETURNING];

    /** Work the agent has now. */
    public const MINE = [self::TAKEN, self::WITH_AGENT, self::RETURNING];

    public const FEE_NONE = 'none';

    public const FEE_DUE = 'due';

    public const FEE_WAITING = 'waiting';

    public const FEE_PAID = 'paid';

    protected $table = 'agent_jobs';

    protected $guarded = ['*'];

    protected $hidden = ['fetch_code', 'proof_path'];

    protected $attributes = ['state' => self::OFFERED, 'fee_state' => self::FEE_NONE, 'earned_paisa' => 0, 'wrong_tries' => 0];

    protected function casts(): array
    {
        return [
            'milli_kg' => 'integer', 'collect_paisa' => 'integer', 'fee_paisa' => 'integer', 'earned_paisa' => 'integer', 'back_percent' => 'integer', 'wrong_tries' => 'integer', 'fetch_code' => 'encrypted',
            'offered_at' => 'datetime', 'offer_until' => 'datetime', 'taken_at' => 'datetime', 'fetch_by' => 'datetime', 'left_at' => 'datetime', 'turned_at' => 'datetime', 'over_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(DeliveryAgent::class, 'delivery_agent_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(AgentOffer::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    /** The agent has it: only now they may read the buyer's name, mobile and address. */
    public function isMine(): bool
    {
        return in_array($this->state, self::MINE, true);
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('agent_jobs.states.'.$this->state, [], $locale);
    }

    /** "সাভার → ধামরাই (কুল্লা)". */
    public function wayText(): string
    {
        return Upazilas::label($this->district, $this->from_upazila).' → '.Upazilas::label($this->district, $this->to_upazila).($this->to_union === null ? '' : ' ('.$this->to_union.')');
    }

    public function auditType(): string
    {
        return 'agent_job';
    }

    public function auditLabel(): string
    {
        return (string) $this->order?->number;
    }
}
