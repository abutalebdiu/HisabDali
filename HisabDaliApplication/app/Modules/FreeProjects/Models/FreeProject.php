<?php

namespace App\Modules\FreeProjects\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Parties\Models\Party;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M47.01 A project of a freelancer or an IT agency. Its id is the id of its
 * operation (type freelance_project), which holds the number (FP-…):
 *
 *     planned ⇄ active ⇄ paused ─▶ completed (handed over) ─▶ active
 *     planned, active, paused ─▶ cancelled ─▶ planned
 *
 * price_minor is the whole price (fixed) or the sum of a month (monthly),
 * hour_minor the price of an hour, all in hundredths of the currency. Written
 * only by Support\Projects. Added by hand (batch 29).
 */
class FreeProject extends Model
{
    use BelongsToBusiness;

    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::ACTIVE, self::PAUSED, self::COMPLETED, self::CANCELLED];

    /** States that take new entries: hours, invoices, money, costs, pay. */
    public const OPEN = [self::PLANNED, self::ACTIVE, self::PAUSED, self::COMPLETED];

    /** Not handed over yet. */
    public const TO_DO = [self::PLANNED, self::ACTIVE, self::PAUSED];

    public const FIXED = 'fixed';

    public const HOURLY = 'hourly';

    public const MONTHLY = 'monthly';

    public const KINDS = [self::FIXED, self::HOURLY, self::MONTHLY];

    /** With "own projects only": the name, or that it is somebody else's (batch 51). */
    public function shownName(): string
    {
        return $this->operation?->isShown() === false ? (string) __('operations.not_yours') : (string) $this->name;
    }

    public $incrementing = false;

    protected $table = 'free_projects';

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::PLANNED, 'source' => 'direct'];

    protected function casts(): array
    {
        return ['price_minor' => 'integer', 'hour_minor' => 'integer', 'cap_minutes' => 'integer', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'completed_on' => 'date:Y-m-d', 'cancelled_on' => 'date:Y-m-d'];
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

    /** Who works on it. */
    public function people(): HasMany
    {
        return $this->hasMany(FreeProjectPerson::class, 'project_id')->withoutGlobalScope('business');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(FreeMilestone::class, 'project_id')->withoutGlobalScope('business')->orderByRaw('coalesce(month, due_on) asc nulls last')->orderBy('created_at')->orderBy('id');
    }

    public function priceChanges(): HasMany
    {
        return $this->hasMany(FreePriceChange::class, 'project_id')->withoutGlobalScope('business')->orderBy('on_day')->orderBy('created_at');
    }

    public function scopeInState(Builder $query, string ...$states): Builder
    {
        return $query->whereIn('free_projects.state', $states);
    }

    /** By name, number or client. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $latin = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($term)), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(free_projects.name) like ?', [$like])->orWhereRaw('lower(free_projects.name) like ?', [$latin])
            ->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))
            ->orWhereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$latin])));
    }

    /** "FP-26-K3T7-0001". */
    public function number(): string
    {
        return (string) $this->operation?->code;
    }

    /** "নতুন ওয়েবসাইট · Bright Pixel LLC" for lists and pickers. */
    public function label(): string
    {
        return $this->name.($this->party ? ' · '.$this->party->name : '');
    }

    public function stateLabel(?string $locale = null): string
    {
        return (string) __('free_projects.states.'.$this->state, [], $locale);
    }

    /** "Upwork", "সরাসরি", or the own words. */
    public function sourceLabel(): string
    {
        return self::sourceName((string) $this->source, $this->source_words);
    }

    public static function sourceName(string $source, ?string $words = null): string
    {
        return $source === 'other' && filled($words) ? (string) $words : (string) __('free_projects.sources.'.$source);
    }

    /** May hours, invoices, money and costs still be written? */
    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    public function isForeign(): bool
    {
        return $this->currency !== Fx::TAKA;
    }

    /** What was agreed: "$1,000", "$20 / ঘণ্টা", "$300 / মাস"; empty while no price is agreed. */
    public function priceText(): string
    {
        $minor = $this->kind === self::HOURLY ? $this->hour_minor : $this->price_minor;

        return $minor === null ? '' : Fx::show($minor, $this->currency).($this->kind === self::FIXED ? '' : ' '.__('free_projects.per.'.$this->kind));
    }

    /** Work that should have been handed over by now. */
    public function isLate(?string $today = null): bool
    {
        return in_array($this->state, self::TO_DO, true) && $this->ends_on !== null && $this->ends_on->toDateString() < ($today ?? now('Asia/Dhaka')->toDateString());
    }

    /** Days until the planned end; minus when it is past; null without one. */
    public function daysLeft(?string $today = null): ?int
    {
        return $this->ends_on === null ? null : (int) CarbonImmutable::parse($today ?? now('Asia/Dhaka')->toDateString())->diffInDays($this->ends_on->toDateString(), false);
    }

    public function auditType(): string
    {
        return 'free_project';
    }

    public function auditLabel(): string
    {
        return trim($this->number().' '.$this->name);
    }
}
