<?php

namespace App\Modules\Agents\Models;

use App\Models\User;
use App\Support\Audit\Mask;
use App\Support\BanglaInput;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M19.05 A person who carries goods for sellers; written only by Agents.
 *
 *     waiting ─approve─▶ active ◀─▶ paused, either ─▶ stopped
 *        └─refuse─▶ refused ─(applies again)─▶ waiting
 *
 * nid, birth_date and relative_mobile read and write as plain text and are
 * encrypted in the table. Added by hand (batch 17).
 */
class DeliveryAgent extends Model
{
    use EncryptsSensitive;
    use HasUuids;

    public const WAITING = 'waiting';

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const STOPPED = 'stopped';

    public const REFUSED = 'refused';

    public const STATES = [self::WAITING, self::ACTIVE, self::PAUSED, self::STOPPED, self::REFUSED];

    public const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    protected $table = 'delivery_agents';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::WAITING, 'resting' => false, 'cash_limit_paisa' => 0, 'jobs_limit' => 0];

    protected function casts(): array
    {
        return ['resting' => 'boolean', 'days' => 'array', 'cash_limit_paisa' => 'integer', 'jobs_limit' => 'integer', 'agreed_at' => 'datetime', 'applied_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zones(): HasMany
    {
        return $this->hasMany(AgentZone::class)->orderBy('district')->orderBy('upazila');
    }

    public function papers(): HasMany
    {
        return $this->hasMany(AgentPaper::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(AgentStep::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /** By number, name, or the last digits of the account's mobile. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = fn (string $v) => '%'.addcslashes(mb_strtolower($v), '%_\\').'%';
        $digits = preg_replace('/\D/', '', (string) BanglaInput::digits($term));

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(delivery_agents.name) like ?', [$like($term)])
            ->orWhereRaw('lower(delivery_agents.number) like ?', [$like((string) BanglaInput::digits($term))])
            ->when(strlen($digits) >= 4, fn (Builder $w) => $w->orWhereHas('user', fn (Builder $u) => $u->where('mobile', 'like', '%'.$digits))));
    }

    public function isActive(): bool
    {
        return $this->state === self::ACTIVE;
    }

    /** What stands on the seller's order and in their books: one name for one agent, whoever else has the same name. */
    public function carrierName(): string
    {
        return mb_substr((string) $this->name, 0, 80).' ('.$this->number.')';
    }

    public function maskedMobile(): string
    {
        return (string) Mask::mobile((string) $this->user?->mobile);
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('agents.states.'.$this->state, [], $locale);
    }

    /** "সাভার, ধামরাই (কুল্লা), ঢাকা". */
    public function areaText(): string
    {
        return $this->zones->groupBy('district')->map(fn ($zones, $district) => $zones->map(fn (AgentZone $z) => $z->label())->join(', ').', '.AgentZone::districtName((string) $district))->join('; ');
    }

    public function auditType(): string
    {
        return 'delivery_agent';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
