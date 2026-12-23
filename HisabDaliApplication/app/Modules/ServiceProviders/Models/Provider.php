<?php

namespace App\Modules\ServiceProviders\Models;

use App\Models\Business;
use App\Modules\ServiceProviders\Support\ProviderGate;
use App\Modules\ServiceRatings\Support\Standing;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M81 A business that takes bookings of services; one person alone is a
 * business too. Written only by App\Modules\ServiceProviders\Support.
 *
 *     draft ─apply─▶ waiting ─admin─▶ active ◀─▶ paused
 *                       └─────admin─▶ refused ─apply─▶ waiting
 *
 * It has no business scope, because buyers read it: pages of the panel ask
 * for the open business themselves (Providers::of). Added by hand (batch 22).
 */
class Provider extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const WAITING = 'waiting';

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const REFUSED = 'refused';

    public const STATES = [self::DRAFT, self::WAITING, self::ACTIVE, self::PAUSED, self::REFUSED];

    public const KINDS = ['solo', 'shop'];

    protected $table = 'service_providers';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DRAFT, 'resting' => false, 'kind' => 'solo', 'at_once' => 1, 'week' => '{}', 'jobs_done' => 0, 'rating_count' => 0, 'photo_public' => false];

    protected function casts(): array
    {
        return ['resting' => 'boolean', 'experience_years' => 'integer', 'visit_paisa' => 'integer', 'at_once' => 'integer', 'jobs_done' => 'integer', 'rating_avg' => 'float', 'rating_count' => 'integer',
            'grace_until' => 'date:Y-m-d', 'grace_told_at' => 'datetime', 'photo_public' => 'boolean', 'terms_at' => 'datetime', 'renamed_at' => 'datetime', 'applied_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** Day of the week (0 = Sunday) => slots, kept as an object also when it is empty or has every day. */
    protected function week(): Attribute
    {
        return Attribute::make(get: fn (?string $value) => (array) json_decode((string) $value, true), set: fn (?array $value) => json_encode((object) ($value ?? [])));
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function areas(): HasMany
    {
        return $this->hasMany(ProviderArea::class, 'service_provider_id')->orderBy('district')->orderBy('upazila');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(ServiceOffer::class, 'service_provider_id');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ServiceRate::class, 'service_provider_id')->orderBy('kind')->orderBy('position')->orderBy('name');
    }

    public function papers(): HasMany
    {
        return $this->hasMany(ProviderPaper::class, 'service_provider_id')->orderByDesc('sent_at');
    }

    public function daysOff(): HasMany
    {
        return $this->hasMany(ProviderDayOff::class, 'service_provider_id')->orderBy('day');
    }

    /** Buyers can book it: seen(), not resting, and not stopped for what it owes HisabDali (M81.09, batch 23: SellerStanding) or for a missing check (M81.10: ProviderGate; each kind of service has its own: ServiceOffer::open), nor in a pause for calling off too often or too few stars (M81.12, batch 24: Standing). */
    public function scopeBookable(Builder $query): Builder
    {
        return Standing::open(ProviderGate::providers($query->seen()))->where('service_providers.resting', false)
            ->whereNotExists(fn ($q) => $q->from('seller_accounts')->whereColumn('seller_accounts.business_id', 'service_providers.business_id')->whereNotNull('seller_accounts.stopped_at'));
    }

    /** It has a public page: let in, and its business is running with this part switched on (/panel/modules). */
    public function scopeSeen(Builder $query): Builder
    {
        return $query->where('service_providers.state', self::ACTIVE)
            ->whereHas('business', fn (Builder $q) => $q->where('businesses.status', 'active')->whereHas('modules', fn (Builder $m) => $m->where('module', 'M81')->where('enabled', true)));
    }

    /** Text search over name, number and the name of the business. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $term === '' ? $query : $query->where(fn (Builder $q) => $q->whereRaw('lower(service_providers.name) like ?', [$like])->orWhereRaw('lower(service_providers.old_name) like ?', [$like])
            ->orWhereRaw('lower(service_providers.number) like ?', [$like])->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(businesses.name) like ?', [$like])));
    }

    public function isActive(): bool
    {
        return $this->state === self::ACTIVE;
    }

    /** The same question as bookable(), asked again for this one: under the lock of a booking, for example. */
    public function isBookable(): bool
    {
        return self::query()->bookable()->whereKey($this->getKey())->exists();
    }

    public function stateLabel(): string
    {
        return (string) __('service_providers.states.'.$this->state);
    }

    /** "সাভার, ঢাকা" */
    public function placeLabel(): string
    {
        return implode(', ', array_filter([Upazilas::label($this->district, $this->upazila), self::districtLabel((string) $this->district)]));
    }

    public static function districtLabel(string $key): string
    {
        return ($row = Locations::district($key)) === null ? $key : SampleCatalog::t($row);
    }

    /** Where it works, in the page's language: "ঢাকা (পুরো জেলা)", "গাজীপুর: শ্রীপুর, কাপাসিয়া". @return list<string> */
    public function areaLabels(): array
    {
        return $this->areas->groupBy('district')->map(fn ($rows, $district) => $rows->contains(fn (ProviderArea $a) => $a->upazila === null)
            ? __('service_providers.whole_district', ['district' => self::districtLabel((string) $district)])
            : self::districtLabel((string) $district).': '.$rows->map(fn (ProviderArea $a) => Upazilas::label((string) $district, $a->upazila))->join(', '))->values()->all();
    }

    public function auditType(): string
    {
        return 'service_provider';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
