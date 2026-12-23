<?php

namespace App\Modules\VehicleIncidents\Support;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\Business;
use App\Modules\DailyDeposits\Support\Arrears;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Duties;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M37.06 Accidents, damage and fines of vehicles: the only writer of
 * vehicle_incidents and of the activities behind them (their type is not
 * offered on the general pages of activities, which belong to a crop
 * cycle). Money is IncidentMoney, pictures are IncidentPhotos.
 *
 *     Incidents::sharesOf($businessId, $partyId);   // what was put on a driver
 *     Incidents::driverAt($businessId, $assetId, '2026-12-23', '21:30');
 *
 * Every change locks the row of the incident first. The number of the case,
 * the place and names never go into the change log. Added by hand
 * (batch 24).
 */
final class Incidents
{
    /** Kind => type of the activity (M31.06). */
    public const TYPES = [VehicleIncident::ACCIDENT => 'vehicle_accident', VehicleIncident::DAMAGE => 'vehicle_accident', VehicleIncident::FINE => 'traffic_fine'];

    /** Kept on the row itself. */
    private const COLUMNS = ['kind', 'day', 'at', 'asset_id', 'driver_id', 'driver_from', 'police_no', 'expected_paisa', 'deadline_on', 'insurance'];

    /** Kept in the JSON of the activity. */
    private const DETAILS = ['place', 'other_side', 'hurt'];

    /**
     * What was put on a driver, the newest first, also what was taken back.
     * How much of a part is still owed follows Arrears: money pays the
     * oldest due first.
     *
     * @return Collection<int, array{id: string, incident_id: string, kind: string, day: string, happened_on: string, label: string, vehicle: string, reason: ?string, paisa: int, left: int, state: string, voucher_id: string}> state: owed, part, paid, back (taken back); label in the language of the page
     */
    public static function sharesOf(string $businessId, string $partyId): Collection
    {
        $rows = VehicleIncidentMoney::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->where('kind', VehicleIncidentMoney::SHARE)
            ->with(['voucher', 'incident.vehicle'])->orderByDesc('day')->orderByDesc('created_at')->orderByDesc('id')->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $left = collect(Arrears::of($businessId, [$partyId])[$partyId] ?? [])->groupBy('voucher')->map(fn (Collection $parts) => (int) $parts->sum('left'));

        return $rows->map(function (VehicleIncidentMoney $row) use ($left) {
            $owed = $row->counts() ? (int) ($left[(string) $row->voucher_id] ?? 0) : 0;

            return [
                'id' => (string) $row->getKey(), 'incident_id' => (string) $row->vehicle_incident_id, 'kind' => $row->incident->kind, 'day' => $row->day->toDateString(), 'happened_on' => $row->incident->day->toDateString(),
                'label' => self::label($row->incident), 'vehicle' => Vehicles::label($row->incident->vehicle), 'reason' => $row->note, 'paisa' => $row->amount_paisa, 'left' => $owed,
                'state' => match (true) {
                    ! $row->counts() => 'back',
                    $owed === 0 => 'paid',
                    $owed < $row->amount_paisa => 'part',
                    default => 'owed',
                },
                'voucher_id' => (string) $row->voucher_id,
            ];
        })->values()->toBase();
    }

    /** "দুর্ঘটনা, ঢাকা থ ১১-১১১১, ২৩-১২-২০২৬" */
    public static function label(VehicleIncident $incident, ?string $locale = null): string
    {
        return __('vehicle_incidents.kinds.'.$incident->kind, [], $locale).', '.Vehicles::label($incident->vehicle).', '.($locale === null ? Display::date($incident->day) : $incident->day->format('d-m-Y'));
    }

    /**
     * Who had the duty then. With a time: the shift it lies in, also the
     * night that began the evening before. Without one: the only driver of
     * that day, or nobody.
     */
    public static function driverAt(string $businessId, string $assetId, string $day, ?string $time = null): ?Driver
    {
        $of = fn (string $d) => Duties::on($businessId, $d)->filter(fn (VehicleDuty $duty) => (string) $duty->asset_id === $assetId);
        $today = $of($day);

        if ($time === null) {
            return $today->pluck('driver')->unique(fn (Driver $d) => $d->getKey())->count() === 1 ? $today->first()->driver : null;
        }

        $early = $of(CarbonImmutable::parse($day)->subDay()->toDateString())->first(fn (VehicleDuty $d) => self::overnight($d) && $time < $d->clock('ends_at'));

        return ($early ?? $today->first(fn (VehicleDuty $d) => match (true) {
            $d->clock('starts_at') === null || $d->clock('ends_at') === null || $d->clock('starts_at') === $d->clock('ends_at') => true,
            self::overnight($d) => $time >= $d->clock('starts_at'),
            default => $time >= $d->clock('starts_at') && $time < $d->clock('ends_at'),
        }))?->driver;
    }

    /**
     * @param  array<string, mixed>  $data  kind, day, at, asset_id, driver (auto, none or an id), place, story, other_side, hurt, police_no, expected_paisa, deadline_on, insurance, form_key
     *
     * @throws IncidentException vehicle, driver, form
     */
    public static function create(Business $business, array $data, ?string $userId): VehicleIncident
    {
        if (! Str::isUuid((string) $data['form_key'])) {
            throw new IncidentException('form');
        }

        return DB::transaction(function () use ($business, $data, $userId) {
            $id = (string) $business->getKey();
            // The row of the vehicle first: a form sent twice comes one after the other.
            $vehicle = self::vehicle($id, (string) $data['asset_id'], lock: true);
            $before = VehicleIncident::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', strtolower($data['form_key']))->first();

            if ($before !== null) {
                return $before;
            }

            $row = new VehicleIncident;
            $row->forceFill(['business_id' => $id, 'form_key' => strtolower($data['form_key']), 'created_by' => $userId]);
            $row->setRelation('vehicle', $vehicle);
            self::fill($row, $data);
            $activity = new Activity;
            $activity->forceFill(['business_id' => $id, 'activity_type' => self::TYPES[$row->kind], 'status' => Activity::DONE, 'created_by' => $userId]);
            self::tell($activity, $row, $data);
            $row->forceFill(['activity_id' => $activity->getKey()])->save();
            $row->setRelation('activity', $activity);
            self::log('created', $row);

            return $row;
        });
    }

    /**
     * What was written is put right. An accident stays an accident and a fine
     * a fine; the vehicle, the day and the driver stay while money stands on
     * them.
     *
     * @param  array<string, mixed>  $data  as create(), without form_key
     *
     * @throws IncidentException vehicle, driver, not_open, kind_fixed, vehicle_fixed, driver_fixed, day_fixed
     */
    public static function change(VehicleIncident $incident, array $data): VehicleIncident
    {
        return self::under($incident, function (VehicleIncident $row) use ($data) {
            self::mustBeOpen($row);

            if (self::TYPES[$data['kind']] !== self::TYPES[$row->kind]) {
                throw new IncidentException('kind_fixed', [], 'kind');
            }

            $old = clone $row;
            $live = $row->money()->live()->get();
            $row->setRelation('vehicle', self::vehicle((string) $row->business_id, (string) $data['asset_id']));
            self::fill($row, $data);

            if ($live->isNotEmpty() && (string) $old->asset_id !== (string) $row->asset_id) {
                throw new IncidentException('vehicle_fixed', [], 'asset_id');
            }

            if ($live->contains('kind', VehicleIncidentMoney::SHARE) && (string) $old->driver_id !== (string) $row->driver_id) {
                throw new IncidentException('driver_fixed', [], 'driver');
            }

            if (($first = $live->min(fn (VehicleIncidentMoney $m) => $m->day->toDateString())) !== null && $row->day->toDateString() > $first) {
                throw new IncidentException('day_fixed', ['day' => Display::date(CarbonImmutable::parse($first))], 'day');
            }

            self::tell($row->activity, $row, $data);
            $row->save();
            $fields = array_values(array_diff(array_keys($row->getChanges()), ['updated_at']));
            self::log('updated', $row, ['fields' => $fields]);
        });
    }

    /** Over and done with: nothing more to pay, to ask for or to wait for. @throws IncidentException not_open */
    public static function settle(VehicleIncident $incident, ?string $userId): VehicleIncident
    {
        return self::under($incident, function (VehicleIncident $row) use ($userId) {
            self::mustBeOpen($row);
            $row->forceFill(['state' => VehicleIncident::SETTLED, 'settled_on' => IncidentSettings::today(), 'settled_by' => $userId])->save();
            self::log('settled', $row);
        });
    }

    /** @throws IncidentException is_open */
    public static function reopen(VehicleIncident $incident): VehicleIncident
    {
        return self::under($incident, function (VehicleIncident $row) {
            if ($row->state !== VehicleIncident::SETTLED) {
                throw new IncidentException('is_open');
            }

            $row->forceFill(['state' => VehicleIncident::OPEN, 'settled_on' => null, 'settled_by' => null])->save();
            self::log('reopened', $row);
        });
    }

    /** Written by mistake. The row stays with the reason; money on it is taken back first. @throws IncidentException not_open, money_first */
    public static function cancel(VehicleIncident $incident, string $reason, ?string $userId): VehicleIncident
    {
        return self::under($incident, function (VehicleIncident $row) use ($reason, $userId) {
            self::mustBeOpen($row);

            if ($row->money()->live()->exists()) {
                throw new IncidentException('money_first', [], 'cancel_reason');
            }

            $row->forceFill(['state' => VehicleIncident::CANCELLED])->save();
            $row->activity->forceFill(['status' => Activity::CANCELLED, 'cancel_reason' => mb_substr($reason, 0, 250), 'cancelled_at' => now(), 'cancelled_by' => $userId, 'version' => (int) $row->activity->version + 1])->save();
            self::log('cancelled', $row, ['reason' => $reason]);
        });
    }

    /** The row, locked: the first lock of everything that writes on an incident. Inside a transaction. */
    public static function lock(VehicleIncident|string $incident): VehicleIncident
    {
        return VehicleIncident::query()->withoutGlobalScope('business')->whereKey($incident instanceof VehicleIncident ? $incident->getKey() : $incident)->lockForUpdate()->firstOrFail()->load(['activity', 'vehicle', 'driver.party']);
    }

    /** @throws IncidentException not_open */
    public static function mustBeOpen(VehicleIncident $row): void
    {
        $row->isOpen() || throw new IncidentException('not_open', ['state' => __('vehicle_incidents.states.'.$row->state)]);
    }

    /** The owner's account is deleted and the business closed with it: words, numbers of cases and pictures go, the money stays for the books. */
    public static function forget(string $userId): void
    {
        VehicleIncident::query()->withoutGlobalScope('business')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))
            ->lazyById(100)->each(fn (VehicleIncident $incident) => DB::transaction(function () use ($incident) {
                $row = self::lock($incident);
                IncidentPhotos::purge($row);
                $row->forceFill(['police_no' => null])->save();
                $row->activity->forceFill(['notes' => null, 'attributes' => ['hurt' => 'none']])->save();
            }));
    }

    /** @param array<string, mixed> $meta */
    public static function log(string $what, VehicleIncident $row, array $meta = []): void
    {
        Audit::record('transport.incident.'.$what, $row, summary: __('vehicle_incidents.audit.'.$what, ['name' => self::label($row, 'bn')], 'bn'), meta: $meta, business: (string) $row->business_id);
    }

    // ------------------------------------------------------------------ steps

    /** @param \Closure(VehicleIncident): void $do */
    private static function under(VehicleIncident $incident, \Closure $do): VehicleIncident
    {
        return DB::transaction(function () use ($incident, $do) {
            $row = self::lock($incident);
            $do($row);
            $incident->setRawAttributes($row->getAttributes(), true);

            return $row;
        });
    }

    private static function vehicle(string $businessId, string $assetId, bool $lock = false): Asset
    {
        // Also one that is sold by now: papers of an accident come late.
        $vehicle = Str::isUuid($assetId) ? Asset::query()->withoutGlobalScope('business')->where('business_id', $businessId)->ofType(Vehicles::TYPE)->whereKey($assetId)->when($lock, fn ($q) => $q->lockForUpdate())->first() : null;

        return $vehicle ?? throw new IncidentException('vehicle', [], 'asset_id');
    }

    /** @param array<string, mixed> $data */
    private static function fill(VehicleIncident $row, array $data): void
    {
        $id = (string) $row->business_id;
        $pick = (string) ($data['driver'] ?? 'none');
        $driver = match (true) {
            $pick === 'auto' => self::driverAt($id, (string) $data['asset_id'], (string) $data['day'], $data['at'] ?? null),
            $pick === 'none' || $pick === '' => null,
            default => (Str::isUuid($pick) ? Driver::query()->withoutGlobalScope('business')->where('business_id', $id)->with('party')->find($pick) : null) ?? throw new IncidentException('driver', [], 'driver'),
        };

        $row->forceFill(array_replace(array_intersect_key($data, array_flip(self::COLUMNS)), ['driver_id' => $driver?->getKey(), 'driver_from' => $driver === null ? null : ($pick === 'auto' ? 'duty' : 'hand')]));
        $row->setRelation('driver', $driver);

        // A fine has a last day, an accident a claim.
        $row->isFine() ? $row->insurance = 'none' : $row->deadline_on = null;
    }

    /** @param array<string, mixed> $data */
    private static function tell(Activity $activity, VehicleIncident $row, array $data): void
    {
        $activity->fill([
            'done_on' => $row->day->toDateString(), 'asset_id' => $row->asset_id, 'party_id' => $row->driver?->party_id, 'notes' => $data['story'] ?? null,
            // "hurt" is always there, so the JSON is never an empty list.
            'attributes' => ['hurt' => $row->isFine() ? 'none' : ($data['hurt'] ?? 'none')] + array_filter(array_intersect_key($data, array_flip(self::DETAILS)), fn ($v) => filled($v)),
        ]);
        $activity->exists && $activity->isDirty() && $activity->version = (int) $activity->version + 1;
        $activity->save();
    }

    private static function overnight(VehicleDuty $duty): bool
    {
        return $duty->clock('starts_at') !== null && $duty->clock('ends_at') !== null && $duty->clock('ends_at') < $duty->clock('starts_at');
    }
}
