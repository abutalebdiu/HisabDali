<?php

namespace App\Modules\ConProjects\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Membership;
use App\Models\Operation;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Models\StockLocation;
use App\Support\Display;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M45.01 A project (site) of a contractor:
 *
 *     planned ─▶ active ⇄ paused
 *                  └─▶ completed (handed over, the time for defects runs) ─▶ closed
 *     planned, active, paused ─▶ cancelled
 *
 * state is the status of its operation (type contract_project), which also
 * holds its number (PJ-…). contract_paisa is the sum now, with the extra
 * work (con_project_changes); base_paisa the sum first agreed; both null
 * while nothing is agreed. Written only by Support\Projects. Added by hand
 * (batch 28).
 */
class ConProject extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const COMPLETED = 'completed';

    public const CLOSED = 'closed';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::ACTIVE, self::PAUSED, self::COMPLETED, self::CLOSED, self::CANCELLED];

    /** States that take new entries: costs, wages, materials, bills, money. */
    public const OPEN = [self::PLANNED, self::ACTIVE, self::PAUSED, self::COMPLETED];

    /** The kinds of the budget: budget_<kind>_paisa. */
    public const BUDGET = ['materials', 'wages', 'hire', 'other'];

    protected $table = 'con_projects';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::PLANNED, 'is_government' => false];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'handed_over_on' => 'date:Y-m-d', 'closed_on' => 'date:Y-m-d', 'defects_until' => 'date:Y-m-d',
            'base_paisa' => 'integer', 'contract_paisa' => 'integer', 'retention_bp' => 'integer', 'defects_months' => 'integer', 'is_government' => 'boolean',
            'budget_materials_paisa' => 'integer', 'budget_wages_paisa' => 'integer', 'budget_hire_paisa' => 'integer', 'budget_other_paisa' => 'integer',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    /** The client. */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    /** The member who looks after the site. */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'manager_membership_id')->withoutGlobalScope('business');
    }

    /** Null until goods first go there: Projects::store() makes it. */
    public function store(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'store_id')->withoutGlobalScope('business');
    }

    /** Extra work (not "changes": Eloquent keeps its own $changes). */
    public function extras(): HasMany
    {
        return $this->hasMany(ConProjectChange::class, 'project_id')->withoutGlobalScope('business')->orderBy('on_day')->orderBy('id');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(ConProgress::class, 'project_id')->withoutGlobalScope('business')->orderByDesc('on_day')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function scopeInState(Builder $query, string ...$states): Builder
    {
        return $query->whereIn('con_projects.state', $states);
    }

    /** By name, number, client, address, tender or work order. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $latin = '%'.addcslashes(mb_strtolower(strtr($term, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)))), '%_\\').'%';

        return $query->where(function (Builder $q) use ($like, $latin) {
            foreach (['name', 'site_address', 'tender_no', 'work_order_no'] as $column) {
                $q->orWhereRaw('lower(con_projects.'.$column.') like ?', [$like]);
                $latin !== $like && $q->orWhereRaw('lower(con_projects.'.$column.') like ?', [$latin]);
            }

            $q->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))
                ->orWhereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$latin]));
        });
    }

    /** "PJ-26-SRV0-0001". */
    public function number(): string
    {
        return (string) $this->operation?->code;
    }

    /** "স্কুল ভবন · উপজেলা প্রকৌশল অফিস" for lists and pickers. */
    public function label(): string
    {
        return $this->name.($this->party ? ' · '.$this->party->name : '');
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('con_projects.states.'.$this->state, [], $locale);
    }

    /** May costs, wages, materials, bills and money still be written? */
    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    public function isOver(): bool
    {
        return ! $this->isOpen();
    }

    /** Is a sum agreed with the client? */
    public function hasContract(): bool
    {
        return (int) $this->contract_paisa > 0;
    }

    /** The whole budget, or null when none of its kinds is written. */
    public function budget(): ?int
    {
        $parts = array_filter(array_map(fn (string $kind) => $this->{'budget_'.$kind.'_paisa'}, self::BUDGET), fn ($sum) => $sum !== null);

        return $parts === [] ? null : (int) array_sum($parts);
    }

    /** Work that should have been over by now. */
    public function isLate(?string $today = null): bool
    {
        return in_array($this->state, [self::PLANNED, self::ACTIVE, self::PAUSED], true) && $this->ends_on !== null
            && $this->ends_on->toDateString() < ($today ?? now('Asia/Dhaka')->toDateString());
    }

    /** Days until the planned end; minus when it is past; null without one. */
    public function daysLeft(?string $today = null): ?int
    {
        return $this->ends_on === null ? null : (int) CarbonImmutable::parse($today ?? now('Asia/Dhaka')->toDateString())->diffInDays($this->ends_on->toDateString(), false);
    }

    /** "বালিয়াডাঙ্গী বাজার, সাভার, ঢাকা". */
    public function placeText(): string
    {
        return implode(', ', array_filter([$this->site_address, Upazilas::label($this->district, $this->upazila), Locations::district($this->district)[app()->getLocale() === 'en' ? 'en' : 'bn'] ?? null]));
    }

    /** "৫" or "৭.৫" percent kept back, as agreed; null when nothing is agreed. */
    public function retentionText(): ?string
    {
        return $this->retention_bp === null ? null : Display::digits(rtrim(rtrim(number_format($this->retention_bp / 100, 2, '.', ''), '0'), '.'));
    }

    public function auditType(): string
    {
        return 'con_project';
    }

    public function auditLabel(): string
    {
        return trim($this->number().' '.$this->name);
    }
}
