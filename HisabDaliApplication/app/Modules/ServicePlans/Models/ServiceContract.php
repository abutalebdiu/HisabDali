<?php

namespace App\Modules\ServicePlans\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M81.16 One yearly contract between a buyer and a provider.
 *
 *     asked ─the provider says yes─▶ active ─its last day went by─▶ ended
 *       │                              │
 *       └─no, no answer, taken back    └─ended early by one of the two, with a reason─▶ cancelled (settled_at: the money is settled too)
 *
 * The terms and the price stay as they were when it was asked for. It has no
 * business scope: buyers read their own, the panel asks for its business.
 * Written only by App\Modules\ServicePlans\Support. Added by hand (batch 48).
 */
class ServiceContract extends Model
{
    use HasUuids;

    public const ASKED = 'asked';

    public const ACTIVE = 'active';

    public const ENDED = 'ended';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::ASKED, self::ACTIVE, self::ENDED, self::CANCELLED];

    protected $table = 'service_contracts';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::ASKED, 'in_books' => false];

    protected function casts(): array
    {
        return ['terms' => 'array', 'service_name' => 'array', 'option_name' => 'array', 'units_count' => 'integer', 'unit_paisa' => 'integer', 'price_paisa' => 'integer', 'wish_month' => 'date:Y-m-d', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d',
            'answer_by' => 'datetime', 'answered_at' => 'datetime', 'closed_at' => 'datetime', 'back_worked_paisa' => 'integer', 'back_paisa' => 'integer', 'back_said_at' => 'datetime', 'back_agreed_at' => 'datetime', 'settled_at' => 'datetime', 'end_told_at' => 'datetime', 'in_books' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ServicePlan::class, 'service_plan_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class, 'service_item_id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(ServiceOption::class, 'service_option_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(self::class, 'renewed_from_id')->where('state', '!=', self::CANCELLED);
    }

    public function units(): HasMany
    {
        return $this->hasMany(ContractUnit::class)->orderBy('sort');
    }

    /** The visits of the term, and the free call-outs after them. */
    public function visits(): HasMany
    {
        return $this->hasMany(ContractVisit::class)->orderByDesc('kind')->orderBy('no');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ContractPayment::class)->orderBy('no');
    }

    public function isActive(): bool
    {
        return $this->state === self::ACTIVE;
    }

    /** It ran at least for a while: refused and unanswered requests never did. */
    public function ran(): bool
    {
        return $this->starts_on !== null;
    }

    public function term(string $key, mixed $else = null): mixed
    {
        return ((array) $this->terms)[$key] ?? $else;
    }

    /** What was paid and not undone. */
    public function paid(): int
    {
        return (int) ($this->relationLoaded('payments') ? $this->payments : $this->payments())->whereNull('undone_at')->sum('amount_paisa');
    }

    /** The share of the visits that are done. */
    public function worked(): int
    {
        return (int) ($this->relationLoaded('visits') ? $this->visits : $this->visits())->where('state', ContractVisit::DONE)->sum('worth_paisa');
    }

    /** What the buyer still owes: the whole price, or after an early end only what was done. */
    public function owed(): int
    {
        return $this->ran() ? max(0, ($this->state === self::CANCELLED ? $this->worked() : $this->price_paisa) - $this->paid()) : 0;
    }

    /** Ended early with something to give back, and that is done: what was paid stands still until it is undone. */
    public function backIsSettled(): bool
    {
        return $this->state === self::CANCELLED && $this->settled_at !== null && $this->back_worked_paisa > 0;
    }

    public function calloutsLeft(): int
    {
        return max(0, (int) $this->term('callouts', 0) - ($this->relationLoaded('visits') ? $this->visits : $this->visits())->where('kind', ContractVisit::CALLOUT)->count());
    }

    /** The name of the service or the option, in the language of the page. */
    public function words(string $what = 'service_name'): string
    {
        $names = (array) $this->{$what};

        return (string) ($names[app()->getLocale() === 'en' ? 'en' : 'bn'] ?? $names['bn'] ?? '');
    }

    public function serviceLabel(): string
    {
        return implode(', ', array_filter([$this->words(), $this->words('option_name')]));
    }

    public function planName(): string
    {
        return (string) $this->term('name');
    }

    public function auditType(): string
    {
        return 'service_contract';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
