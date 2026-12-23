<?php

namespace App\Modules\FreeRenewals\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\Parties\Models\Party;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M47.05 A domain, hosting or the like of a client that has to be renewed. Written only by Support\Renewals. Added by hand (batch 29). */
class FreeRenewal extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ACTIVE = 'active';

    /** No longer renewed; it stays in the history. */
    public const ENDED = 'ended';

    /** Who pays the provider. */
    public const US = 'us';

    public const CLIENT = 'client';

    public const PAYERS = [self::US, self::CLIENT];

    protected $table = 'free_renewals';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::ACTIVE, 'payer' => self::US, 'months' => 12, 'auto_renew' => false];

    protected function casts(): array
    {
        return ['ends_on' => 'date:Y-m-d', 'told_for' => 'date:Y-m-d', 'told_step' => 'integer', 'months' => 'integer', 'auto_renew' => 'boolean', 'cost_minor' => 'integer', 'price_minor' => 'integer'];
    }

    /** The client. */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(FreeProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(FreeRenewalStep::class, 'renewal_id')->withoutGlobalScope('business');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('state'), self::ACTIVE);
    }

    /** By name, provider or client. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $likes = array_unique(array_map(fn (string $t) => '%'.addcslashes(mb_strtolower($t), '%_\\').'%', [$term, (string) BanglaInput::digits($term)]));

        return $query->where(function (Builder $q) use ($likes) {
            foreach ($likes as $like) {
                $q->orWhereRaw('lower(free_renewals.name) like ?', [$like])->orWhereRaw('lower(free_renewals.provider) like ?', [$like])->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]));
            }
        });
    }

    public function isActive(): bool
    {
        return $this->state === self::ACTIVE;
    }

    /** Whole days to the last day (Asia/Dhaka), below 0 when it is over. */
    public function daysLeft(?string $today = null): int
    {
        return (int) CarbonImmutable::parse($today ?? now('Asia/Dhaka')->toDateString())->diffInDays($this->ends_on->toDateString(), false);
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('free_renewals.kinds.'.$this->kind, [], $locale);
    }

    /** "example.com · Domain". */
    public function label(): string
    {
        return $this->name.' · '.$this->kindLabel();
    }

    public function auditType(): string
    {
        return 'free_renewal';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
