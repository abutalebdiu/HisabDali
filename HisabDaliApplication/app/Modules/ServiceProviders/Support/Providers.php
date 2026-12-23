<?php

namespace App\Modules\ServiceProviders\Support;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Membership;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderArea;
use App\Modules\ServiceProviders\Models\ProviderDayOff;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use App\Modules\ServiceProviders\Models\ServiceRate;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M81.02, M81.03 Who offers services: the only place that writes
 * service_providers, their areas, their week and their days off (prices:
 * Offers).
 *
 *  - A business fills in its page and sends it; an admin lets it in, refuses
 *    it, pauses it or opens it again. Nobody decides on a business of their own.
 *  - Areas, prices and times count at once, also after it was let in; a new
 *    name goes to the audit log and stays visible to the admin.
 *  - Verified mark, photo, skill and police clearance: ProviderChecks (M81.10);
 *    nobody is let in before what is needed there is done.
 *
 * Added by hand (batch 22).
 */
final class Providers
{
    /** Fields of the page that the business fills in. */
    private const FIELDS = ['name', 'kind', 'experience_years', 'about', 'district', 'upazila', 'visit_paisa', 'at_once'];

    /** Decision => [states it starts from, state after it]. */
    private const DECISIONS = [
        'let_in' => [[Provider::WAITING], Provider::ACTIVE],
        'refuse' => [[Provider::WAITING], Provider::REFUSED],
        'pause' => [[Provider::ACTIVE], Provider::PAUSED],
        'open' => [[Provider::PAUSED], Provider::ACTIVE],
    ];

    /** Decisions that need words, which the business reads. */
    public const WITH_REASON = ['refuse', 'pause'];

    public static function of(Business $business): ?Provider
    {
        return Provider::query()->where('business_id', $business->getKey())->with('areas')->first();
    }

    /**
     * Fill in or change the page.
     *
     * @param  array<string, mixed>  $data  name, kind, experience_years, about, district, upazila, visit_paisa, at_once
     * @param  list<array{district: string, upazila: ?string}>|null  $areas  upazila null = the whole district; null = the areas stay as they are
     */
    public static function save(Business $business, array $data, ?array $areas = null): Provider
    {
        return DB::transaction(function () use ($business, $data, $areas) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = Provider::query()->where('business_id', $business->getKey())->lockForUpdate()->with('areas')->first();
            $data = array_intersect_key($data, array_flip(self::FIELDS));
            $new = $row === null;

            if ($new) {
                $row = (new Provider)->forceFill(['business_id' => $business->getKey(), 'number' => self::nextNumber()]);
                $row->slug = self::slug((string) $data['name'], (string) $row->number);
            }

            $before = $new ? [] : [...$row->only(self::FIELDS), 'areas' => self::areaText($row)];
            $renamed = ! $new && isset($data['name']) && $data['name'] !== $row->name && in_array($row->state, [Provider::ACTIVE, Provider::PAUSED], true);

            if ($renamed) {
                // The name HisabDali let in stays beside the new one, however often it changes before the next decision.
                $first = $row->old_name ?? $row->name;
                $row->forceFill($first === $data['name'] ? ['old_name' => null, 'renamed_at' => null] : ['old_name' => $first, 'renamed_at' => now()]);
                Audit::record('commerce.service_provider.renamed', $row, summary: __('service_providers.audit.renamed', ['number' => $row->number, 'old' => $row->name, 'new' => $data['name']], 'bn'), changes: ['name' => [$row->name, $data['name']]], business: $business);
            }

            $row->forceFill($data)->save();
            ! $new && $row->wasChanged('kind') && ProviderChecks::photoKindChanged($row);
            if ($areas !== null) {
                self::setAreas($row, $areas);
            }
            $row->load('areas');
            $changes = $new ? [] : Audit::compare($before, [...$row->only(self::FIELDS), 'areas' => self::areaText($row)]);

            if ($renamed) {
                unset($changes['name']);
            }
            if ($new || $changes !== []) {
                $key = $new ? 'created' : 'changed';
                Audit::record('commerce.service_provider.'.$key, $row, summary: __('service_providers.audit.'.$key, ['number' => $row->number, 'name' => $row->name], 'bn'), changes: $changes, business: $business);
            }

            return $row;
        });
    }

    /**
     * M81.03 One district of its areas: the whole of it, some upazilas, or nothing any more.
     *
     * @param  list<string>|null  $upazilas  Bangla names; null = the whole district; [] = it does not go there any more
     *
     * @throws ServiceProviderException too_many_areas
     */
    public static function setDistrict(Provider $provider, string $district, ?array $upazilas): Provider
    {
        return self::under($provider, function (Provider $row) use ($district, $upazilas) {
            $row->load('areas');
            $was = self::areaText($row);
            $areas = $row->areas->where('district', '!=', $district)->map(fn (ProviderArea $a) => ['district' => $a->district, 'upazila' => $a->upazila])->values()->all();
            array_push($areas, ...array_map(fn (?string $u) => ['district' => $district, 'upazila' => $u], $upazilas ?? [null]));

            if (count($areas) > (int) ProviderRules::get('areas_max')) {
                throw new ServiceProviderException('too_many_areas', ['most' => Display::number(ProviderRules::get('areas_max'))], 'areas');
            }

            self::setAreas($row, $areas);
            $changes = Audit::compare(['areas' => $was], ['areas' => self::areaText($row->load('areas'))]);

            if ($changes !== []) {
                Audit::record('commerce.service_provider.areas', $row, summary: __('service_providers.audit.areas', ['number' => $row->number], 'bn'), changes: $changes, business: (string) $row->business_id);
            }
        });
    }

    /** Takes no new bookings for now, and back. What is confirmed stays. */
    public static function rest(Provider $provider, bool $resting): Provider
    {
        return self::under($provider, function (Provider $row) use ($resting) {
            if ($row->resting === $resting) {
                return;
            }

            $row->forceFill(['resting' => $resting])->save();
            Audit::record('commerce.service_provider.resting', $row, summary: __('service_providers.audit.'.($resting ? 'resting' : 'working'), ['number' => $row->number], 'bn'), changes: ['resting' => [! $resting, $resting]], business: (string) $row->business_id);
        });
    }

    /** What is still needed before it can be sent, or before anybody can find it. @return list<string> of price, area, time */
    public static function missing(Provider $provider): array
    {
        $areas = $provider->relationLoaded('areas') ? $provider->areas->isNotEmpty() : $provider->areas()->exists();
        $hours = array_filter((array) $provider->week, fn ($slots) => array_intersect((array) $slots, Slots::all()) !== []) !== [];

        return array_values(array_filter([Offers::shown($provider, true)->isEmpty() ? 'price' : null, $areas ? null : 'area', $hours ? null : 'time']));
    }

    /**
     * $agree: the owner ($userId) ticked the terms of providers; needed once for each text of them.
     *
     * @throws ServiceProviderException state, missing, terms, terms_owner
     */
    public static function send(Provider $provider, ?string $userId = null, bool $agree = false): Provider
    {
        return self::under($provider, function (Provider $row) use ($userId, $agree) {
            if (! in_array($row->state, [Provider::DRAFT, Provider::REFUSED], true)) {
                throw new ServiceProviderException('state', ['state' => $row->stateLabel()]);
            }

            self::mustBeWhole($row, ProviderChecks::toSend($row));

            if (! ProviderChecks::agreed($row)) {
                $agree && $userId !== null ? ProviderChecks::agree($row, $userId) : throw new ServiceProviderException('terms', [], 'terms');
                $row->refresh();
            }

            $row->forceFill(['state' => Provider::WAITING, 'applied_at' => now(), 'reason' => null])->save();
            Audit::record('commerce.service_provider.sent', $row, summary: __('service_providers.audit.sent', ['number' => $row->number, 'name' => $row->name], 'bn'), business: (string) $row->business_id);
            DB::afterCommit(fn () => ProviderNotices::support($row));
        });
    }

    // ------------------------------------------------------ the week and the days off

    /** @param array<int|string, list<string>> $week day of the week (0 = Sunday) => slots */
    public static function setWeek(Provider $provider, array $week): Provider
    {
        return self::under($provider, function (Provider $row) use ($week) {
            $clean = [];

            for ($d = 0; $d < 7; $d++) {
                $slots = array_values(array_unique(array_filter((array) ($week[$d] ?? []), fn ($s) => is_string($s) && Slots::isSlot($s))));
                sort($slots);

                if ($slots !== []) {
                    $clean[(string) $d] = $slots;
                }
            }

            $text = fn (array $w) => collect($w)->map(fn ($slots, $d) => $d.': '.implode(' ', (array) $slots))->join('; ');
            $changes = Audit::compare(['week' => $text($row->week)], ['week' => $text($clean)]);
            $row->forceFill(['week' => $clean])->save();

            if ($changes !== []) {
                Audit::record('commerce.service_provider.week', $row, summary: __('service_providers.audit.week', ['number' => $row->number], 'bn'), changes: $changes, business: (string) $row->business_id);
            }
        });
    }

    /** A day off, or some slots of it; the same day written again takes the place of the old one. @param list<string>|null $slots null = the whole day */
    public static function setDayOff(Provider $provider, string $day, ?array $slots, ?string $note): Provider
    {
        return self::under($provider, function (Provider $row) use ($day, $slots, $note) {
            $off = ProviderDayOff::query()->where('service_provider_id', $row->getKey())->whereDate('day', $day)->first() ?? (new ProviderDayOff)->forceFill(['service_provider_id' => $row->getKey(), 'day' => $day]);
            $off->forceFill(['slots' => $slots === null || $slots === [] ? null : array_values($slots), 'note' => $note])->save();
            // Days that are over are of no use to anybody.
            ProviderDayOff::query()->where('service_provider_id', $row->getKey())->where('day', '<', Availability::firstDay())->delete();
        });
    }

    public static function dropDayOff(Provider $provider, string $id): void
    {
        self::under($provider, fn (Provider $row) => ProviderDayOff::query()->where('service_provider_id', $row->getKey())->whereKey($id)->delete());
    }

    // ------------------------------------------------------ the admin's side

    /** @return list<string> */
    public static function decisions(Provider $provider): array
    {
        return array_keys(array_filter(self::DECISIONS, fn (array $d) => in_array($provider->state, $d[0], true)));
    }

    /** @throws ServiceProviderException state, own_business, missing, business_closed, reason */
    public static function decide(Provider $provider, string $decision, ?string $reason, string $adminId): Provider
    {
        return self::under($provider, function (Provider $row) use ($decision, $reason, $adminId) {
            [$from, $to] = self::DECISIONS[$decision];

            if (! in_array($row->state, $from, true)) {
                throw new ServiceProviderException('state', ['state' => $row->stateLabel()]);
            }
            if (self::isOwn($row, $adminId)) {
                throw new ServiceProviderException('own_business');
            }
            if (in_array($decision, self::WITH_REASON, true) && blank($reason)) {
                throw new ServiceProviderException('reason', [], 'reason');
            }
            if ($to === Provider::ACTIVE && $row->business?->status !== 'active') {
                throw new ServiceProviderException('business_closed');
            }
            if ($decision === 'let_in') {
                self::mustBeWhole($row, ProviderChecks::missing($row));
            }

            $was = $row->state;
            $reason = in_array($decision, self::WITH_REASON, true) ? $reason : null;
            // The admin has seen the name that stands there now.
            $row->forceFill(['state' => $to, 'reason' => $reason, 'decided_at' => now(), 'decided_by' => $adminId, 'old_name' => null, 'renamed_at' => null])->save();
            Audit::record('admin.service_provider.'.$decision, $row, summary: __('service_providers.audit.'.$decision, ['number' => $row->number, 'name' => $row->name], 'bn'), changes: ['state' => [$was, $to]], meta: array_filter(['reason' => $reason]), business: $row->business ?? false);
            DB::afterCommit(fn () => ProviderNotices::decided($row, $decision, $reason));
        });
    }

    /** The admin owns this business or works there. */
    public static function isOwn(Provider $provider, string $adminId): bool
    {
        return (string) $provider->business?->owner_id === $adminId
            || Membership::query()->withoutGlobalScope('business')->where('business_id', $provider->business_id)->where('user_id', $adminId)->where('status', Membership::ACTIVE)->exists();
    }

    /** What happened to this page, the newest first. @return Collection<int, AuditLog> */
    public static function history(Provider $provider, int $most = 30): Collection
    {
        return AuditLog::query()->where('subject_type', $provider->auditType())->where('subject_id', (string) $provider->getKey())->orderByDesc('id')->limit($most)->get();
    }

    /** The account of the owner is deleted and the business closed: its page goes, with prices, areas and words. Inside AccountDeletion's transaction. */
    public static function forget(string $ownerId, string $erased): void
    {
        foreach (Provider::query()->whereHas('business', fn ($q) => $q->where('owner_id', $ownerId))->lockForUpdate()->get() as $row) {
            foreach ([ProviderArea::class, ServiceOffer::class, ServiceRate::class, ProviderDayOff::class] as $model) {
                $model::query()->where('service_provider_id', $row->getKey())->delete();
            }

            ProviderChecks::forget($row);
            // The row itself stays: old bookings say who was asked.
            $row->forceFill(['state' => Provider::PAUSED, 'resting' => true, 'name' => $erased, 'old_name' => null, 'renamed_at' => null, 'about' => null, 'experience_years' => null, 'visit_paisa' => null, 'week' => [], 'reason' => null, 'slug' => mb_strtolower((string) $row->number)])->save();
        }
    }

    // -------------------------------------------------------------- inside

    /** @param list<string> $checks what is missing of the checks (M81.10) */
    private static function mustBeWhole(Provider $row, array $checks): void
    {
        if (($missing = [...self::missing($row), ...$checks]) !== []) {
            throw new ServiceProviderException('missing', ['list' => implode(', ', array_map(fn (string $m) => __('service_providers.missing.'.$m), $missing))]);
        }
    }

    /** @param list<array{district: string, upazila: ?string}> $areas */
    private static function setAreas(Provider $row, array $areas): void
    {
        // A whole district says more than some of its upazilas.
        $whole = collect($areas)->whereNull('upazila')->pluck('district')->unique();
        $want = collect($areas)->reject(fn (array $a) => $a['upazila'] !== null && $whole->contains($a['district']))->keyBy(fn (array $a) => $a['district'].'|'.$a['upazila']);
        $have = ProviderArea::query()->where('service_provider_id', $row->getKey())->get()->keyBy(fn (ProviderArea $a) => $a->district.'|'.$a->upazila);

        ProviderArea::query()->whereKey($have->diffKeys($want)->map(fn (ProviderArea $a) => $a->getKey())->values()->all())->delete();

        foreach ($want->diffKeys($have) as $area) {
            (new ProviderArea)->forceFill(['service_provider_id' => $row->getKey(), 'district' => $area['district'], 'upazila' => $area['upazila']])->save();
        }
    }

    /** The areas as the audit log keeps them, the same in every language. */
    private static function areaText(Provider $row): string
    {
        return $row->areas->map(fn (ProviderArea $a) => trim($a->district.' '.$a->upazila))->sort()->join('; ');
    }

    /** @param Closure(Provider): mixed $do */
    private static function under(Provider $provider, Closure $do): Provider
    {
        return DB::transaction(function () use ($provider, $do) {
            $row = Provider::query()->whereKey($provider->getKey())->lockForUpdate()->firstOrFail();
            $do($row);

            return $row->refresh()->load('areas');
        });
    }

    /** "cool-care-sp-00001"; a name in Bangla leaves only the number. */
    private static function slug(string $name, string $number): string
    {
        $latin = Str::slug((string) preg_replace('/[^\x20-\x7E]+/', ' ', (string) BanglaInput::digits($name)));

        return ltrim(rtrim(mb_substr($latin, 0, 45), '-').'-'.mb_strtolower($number), '-');
    }

    /** SP-00001. */
    private static function nextNumber(): string
    {
        $stem = ProviderRules::get('number_prefix').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('service_providers.number'))");
        $last = DB::table('service_providers')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) ProviderRules::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
