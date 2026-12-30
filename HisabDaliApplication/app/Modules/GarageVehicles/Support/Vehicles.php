<?php

namespace App\Modules\GarageVehicles\Support;

use App\Models\Business;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\GarageVehicles\Models\GarageVehicleOwner;
use App\Modules\GarageVehicles\Models\GarageVehicleReading;
use App\Modules\TailorMeasures\Support\Customers;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\Vehicles\Support\RegNo;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M84.01 The only writer of garage_vehicles, garage_vehicle_owners and
 * garage_vehicle_readings.
 *
 *  - A number is kept as typed, with one key for all ways of writing it; the
 *    same number twice in one garage shows the vehicle that is there.
 *  - The owner is a party of the common way. When the vehicle is sold, the new
 *    owner gets a row with his first day; the earlier jobs keep their customer.
 *  - A meter that says less than before needs a word from a person; counting
 *    the km of a day starts anew from there.
 *  - Locks: one at a time in a business for new vehicles, then the vehicle.
 *
 * Added by hand (batch 47).
 */
final class Vehicles
{
    /** Two readings have to be so many days apart to say anything about a day. */
    public const DAYS_APART = 14;

    private const PER_PAGE_SEARCH = 20;

    // -------------------------------------------------------------- reading

    public static function find(Business $business, ?string $id): ?GarageVehicle
    {
        return Str::isUuid($id) ? self::query($business)->with('party')->find($id) : null;
    }

    /** @return Builder<GarageVehicle> */
    public static function query(Business $business): Builder
    {
        return GarageVehicle::query()->withoutGlobalScope('business')->where('garage_vehicles.business_id', $business->getKey());
    }

    /** By any part of the number (the last digits are enough, in Bangla or English), the name in own words, the model, or the name or mobile of the customer. @return Collection<int, GarageVehicle> with party */
    public static function search(Business $business, string $words, int $limit = self::PER_PAGE_SEARCH): Collection
    {
        return self::matching(self::query($business), $words)->with('party')->orderByRaw("state = 'on' desc")->orderByDesc('updated_at')->limit($limit)->get();
    }

    /** The same as a condition on a query of garage_vehicles, for lists with pages. @param Builder<GarageVehicle> $query @return Builder<GarageVehicle> */
    public static function matching(Builder $query, string $words): Builder
    {
        $words = trim((string) BanglaInput::digits(mb_substr($words, 0, 80)));

        if ($words === '') {
            return $query;
        }

        $key = (string) RegNo::key($words);

        return $query->where(fn ($q) => self::like($q, ['garage_vehicles.name', 'garage_vehicles.model', 'garage_vehicles.reg_no'], $words)
            ->when($key !== '', fn ($w) => $w->orWhere('reg_key', 'like', '%'.addcslashes($key, '\\%_').'%'))
            ->orWhereHas('party', fn ($p) => self::person($p, $words)));
    }

    /** A customer by a part of the name, or by at least four digits of the mobile. @param Builder<\App\Modules\Parties\Models\Party> $query @return Builder<\App\Modules\Parties\Models\Party> */
    public static function person(Builder $query, string $words): Builder
    {
        $words = trim((string) BanglaInput::digits($words));
        $digits = ltrim((string) preg_replace('/\D/', '', $words), '0');

        return $query->where(fn ($q) => self::like($q, ['parties.name'], $words)->when(strlen($digits) >= 4 && preg_match('/^[\d\s+\-]+$/', $words) === 1, fn ($w) => $w->orWhere('mobile', 'like', '%'.$digits.'%')));
    }

    /** The one that has this number, however it is written. */
    public static function byNumber(Business $business, ?string $regNo): ?GarageVehicle
    {
        $key = RegNo::key($regNo);

        return $key === null ? null : self::query($business)->with('party')->where('reg_key', $key)->first();
    }

    /** What the meter said last. */
    public static function lastKm(GarageVehicle $vehicle): ?int
    {
        return self::lastReading($vehicle)?->km;
    }

    public static function lastReading(GarageVehicle $vehicle, ?string $exceptJob = null): ?GarageVehicleReading
    {
        return self::readings($vehicle)->when($exceptJob !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('job_id')->orWhere('job_id', '!=', $exceptJob)))->first();
    }

    /** Km on a usual day, out of the readings of the last year since the meter was last changed; null when there are no two of them DAYS_APART. An estimate, never a promise. */
    public static function perDay(GarageVehicle $vehicle): ?float
    {
        $rows = self::readings($vehicle)->limit(100)->get();
        $last = $rows->first();
        $first = null;

        if ($last === null) {
            return null;
        }

        $since = CarbonImmutable::parse($last->read_on->toDateString())->subYear()->toDateString();

        // From the newest back to the last change of the meter, or a year.
        foreach ($rows as $row) {
            if ($row->read_on->toDateString() < $since) {
                break;
            }

            $first = $row;

            if ($row->odd) {
                break;
            }
        }

        $days = (int) $first->read_on->diffInDays($last->read_on);

        return $days >= self::DAYS_APART && $last->km > $first->km ? round(($last->km - $first->km) / $days, 2) : null;
    }

    /** Makes and models he typed before, the most used first. @return list<string> */
    public static function models(Business $business, int $limit = 60): array
    {
        return self::query($business)->whereNotNull('model')->groupBy('model')->orderByRaw('count(*) desc')->orderBy('model')->limit($limit)->pluck('model')->all();
    }

    // -------------------------------------------------------------- writing

    /**
     * A new vehicle, or the facts of one changed (not its owner: changeOwner()).
     *
     * @param  array<string, mixed>  $data  reg_no, name, kind, model, year, colour, driver, note, state; new: party_id, or owner_name and mobile, same_person; km, km_ok (first reading)
     *
     * @throws GarageVehicleException|TailorException reg_or_name, reg_no, reg_there (with ->there), kind, driver_number
     */
    public static function write(Business $business, array $data, string $userId, ?GarageVehicle $vehicle = null): GarageVehicle
    {
        return DB::transaction(function () use ($business, $data, $userId, $vehicle) {
            // The same number typed by two people at once.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['garage.vehicle:'.$business->getKey()]);
            $row = $vehicle === null ? new GarageVehicle : self::lock($vehicle);
            $facts = self::facts($data);
            $there = $facts['reg_key'] === null ? null : self::query($business)->with('party')->where('reg_key', $facts['reg_key'])->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->first();

            if ($there !== null) {
                throw new GarageVehicleException('reg_there', ['name' => $there->label()], 'reg_no', $there);
            }

            $shown = fn () => $row->only(['reg_no', 'kind', 'model', 'state']);

            if ($row->exists) {
                $before = $shown();
                $row->forceFill($facts);

                if ($row->isDirty()) {
                    $row->save();
                    Audit::record('service.garage.vehicle.updated', $row, summary: __('garage_vehicles.audit.updated', ['name' => $row->label()], 'bn'), changes: Audit::compare($before, $shown()), business: $business);
                }

                return $vehicle->setRawAttributes($row->getAttributes(), true);
            }

            $party = Customers::of($business, ['name' => $data['owner_name'] ?? null] + $data);
            $row->forceFill($facts + ['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId])->save();
            $row->setRelation('party', $party);
            (new GarageVehicleOwner)->forceFill(['business_id' => $business->getKey(), 'vehicle_id' => $row->getKey(), 'party_id' => $party->getKey(), 'from_on' => self::today(), 'created_by' => $userId])->save();
            Audit::record('service.garage.vehicle.created', $row, summary: __('garage_vehicles.audit.created', ['name' => $row->label()], 'bn'), business: $business);
            filled($data['km'] ?? null) && self::read($row, self::today(), (int) $data['km'], $userId, (bool) ($data['km_ok'] ?? false));

            return $row;
        });
    }

    /** The vehicle was sold: whose it is from this day. The jobs before keep their customer. @param array<string, mixed> $data party_id, or owner_name and mobile, same_person @throws GarageVehicleException|TailorException same_owner, owner_day */
    public static function changeOwner(GarageVehicle $vehicle, array $data, ?string $day, string $userId): GarageVehicle
    {
        return DB::transaction(function () use ($vehicle, $data, $day, $userId) {
            $row = self::lock($vehicle);
            $business = Business::query()->findOrFail($row->business_id);
            $party = Customers::of($business, ['name' => $data['owner_name'] ?? null] + $data);
            $day = filled($day) ? (string) $day : self::today();
            $now = GarageVehicleOwner::query()->withoutGlobalScope('business')->where('vehicle_id', $row->getKey())->whereNull('until_on')->firstOrFail();

            if ((string) $party->getKey() === (string) $row->party_id) {
                throw new GarageVehicleException('same_owner', ['name' => $party->name], 'owner_name');
            }
            // The first owner may have come after the day the vehicle was written: then only "not in the future" counts.
            if ($day > self::today() || ($day < $now->from_on->toDateString() && GarageVehicleOwner::query()->withoutGlobalScope('business')->where('vehicle_id', $row->getKey())->count() > 1)) {
                throw new GarageVehicleException('owner_day', ['day' => Display::date($now->from_on)], 'owner_from');
            }

            $now->forceFill(['until_on' => $day, 'from_on' => min($now->from_on->toDateString(), $day)])->save();
            (new GarageVehicleOwner)->forceFill(['business_id' => $row->business_id, 'vehicle_id' => $row->getKey(), 'party_id' => $party->getKey(), 'from_on' => $day, 'created_by' => $userId])->save();
            $row->forceFill(['party_id' => $party->getKey(), 'state' => GarageVehicle::ON])->save();
            Audit::record('service.garage.vehicle.owner', $row, summary: __('garage_vehicles.audit.owner', ['name' => $row->label()], 'bn'), business: $business);

            return $vehicle->setRawAttributes($row->getAttributes(), true)->setRelation('party', $party);
        });
    }

    /**
     * What the meter said on a day; for a job one reading, changed with the job.
     *
     * @throws GarageVehicleException km, km_less
     */
    public static function read(GarageVehicle $vehicle, string $day, int $km, ?string $userId, bool $ok = false, ?string $jobId = null): GarageVehicleReading
    {
        if ($km < 0 || $km > 9999999) {
            throw new GarageVehicleException('km', [], 'km');
        }

        return DB::transaction(function () use ($vehicle, $day, $km, $userId, $ok, $jobId) {
            self::lock($vehicle);
            $row = $jobId === null ? null : GarageVehicleReading::query()->withoutGlobalScope('business')->where('job_id', $jobId)->first();

            if ($row !== null && $row->km === $km && $row->read_on->toDateString() === $day) {
                return $row;
            }

            // The last one before this day or on it; a job written later may stand in between.
            $last = self::readings($vehicle)->where('read_on', '<=', $day)->when($row !== null, fn ($q) => $q->whereKeyNot($row->getKey())->where('created_at', '<=', $row->created_at))->first();
            $less = $last !== null && $km < $last->km;

            if ($less && ! $ok) {
                throw new GarageVehicleException('km_less', ['km' => Display::number($last->km), 'day' => Display::date($last->read_on)], 'km_ok');
            }

            $row ??= new GarageVehicleReading;
            $row->forceFill(['business_id' => $vehicle->business_id, 'vehicle_id' => $vehicle->getKey(), 'read_on' => $day, 'km' => $km, 'odd' => $less, 'job_id' => $jobId] + ($row->exists ? [] : ['created_by' => $userId]))->save();

            return $row;
        });
    }

    /** A job was called off, or its km was wiped: its reading goes. */
    public static function unread(string $jobId): void
    {
        GarageVehicleReading::query()->withoutGlobalScope('business')->where('job_id', $jobId)->delete();
    }

    /** The vehicle as it is now, for nobody else until the transaction ends. */
    public static function lock(GarageVehicle $vehicle): GarageVehicle
    {
        return GarageVehicle::query()->withoutGlobalScope('business')->whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();
    }

    /** The owner deletes the account: words about people and their vehicles in the closed garages go. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('garage_vehicles')->whereIn('business_id', $closed)->update(['reg_no' => null, 'reg_key' => null, 'name' => null, 'driver' => null, 'note' => null]);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // --------------------------------------------------------------- inside

    /** Words with English digits, found also where they were written with Bangla ones. @param list<string> $columns */
    private static function like(Builder $query, array $columns, string $words): Builder
    {
        $bangla = strtr($words, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']);

        foreach ($columns as $column) {
            foreach (array_unique([$words, $bangla]) as $one) {
                $query->orWhereRaw('lower('.$column.') like ?', ['%'.addcslashes(mb_strtolower($one), '\\%_').'%']);
            }
        }

        return $query;
    }

    /** @return Builder<GarageVehicleReading> the newest first */
    private static function readings(GarageVehicle $vehicle): Builder
    {
        return GarageVehicleReading::query()->withoutGlobalScope('business')->where('vehicle_id', $vehicle->getKey())->orderByDesc('read_on')->orderByDesc('created_at')->orderByDesc('id');
    }

    /** @param array<string, mixed> $data @return array<string, mixed> columns @throws GarageVehicleException */
    private static function facts(array $data): array
    {
        $regNo = RegNo::clean($data['reg_no'] ?? null);
        $key = RegNo::key($regNo);
        $name = self::text($data['name'] ?? null, 80);

        if ($regNo !== null && ($key === null || preg_match('/\d/', $key) !== 1)) {
            throw new GarageVehicleException('reg_no', [], 'reg_no');
        }
        if ($regNo === null && $name === null) {
            throw new GarageVehicleException('reg_or_name', [], 'reg_no');
        }

        $driver = self::text($data['driver'] ?? null, 60);

        // Only a name: a number of the driver has no place here.
        if ($driver !== null && preg_match('/\d{6,}/', (string) preg_replace('/[\s\-]/', '', (string) BanglaInput::digits($driver))) === 1) {
            throw new GarageVehicleException('driver_number', [], 'driver');
        }

        return [
            'reg_no' => $regNo === null ? null : mb_substr($regNo, 0, 40), 'reg_key' => $key, 'name' => $name,
            'kind' => in_array($data['kind'] ?? null, GarageVehicle::KINDS, true) ? (string) $data['kind'] : throw new GarageVehicleException('kind', [], 'kind'),
            'model' => self::text($data['model'] ?? null, 80), 'year' => filled($data['year'] ?? null) ? (int) $data['year'] : null, 'colour' => self::text($data['colour'] ?? null, 30),
            'driver' => $driver, 'note' => self::text($data['note'] ?? null, 500), 'state' => ($data['state'] ?? null) === GarageVehicle::AWAY ? GarageVehicle::AWAY : GarageVehicle::ON,
        ];
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
