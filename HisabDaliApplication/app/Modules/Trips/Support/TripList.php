<?php

namespace App\Modules\Trips\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Trips\Models\Trip;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * M39.04 The list of trips and the report over a time: trips that began in
 * it, each with its whole income, cost and profit from the books, or the
 * sums of each vehicle or driver; on the page, on paper, in Excel. Reads
 * only. Added by hand (batch 24).
 */
final class TripList
{
    public const REPORT = 'transport.trip.profit';

    /** One row for each trip, vehicle or driver. */
    public const BY = ['vehicle', 'trip', 'driver', 'route'];

    /** @param array{q?: string, state?: ?string, asset?: ?string, driver?: ?string, party?: ?string} $filters @return Builder<Trip> */
    public static function query(string $businessId, array $filters): Builder
    {
        $query = Trip::query()->withoutGlobalScope('business')->where('trips.business_id', $businessId)
            ->when($filters['state'] ?? null, fn (Builder $q, string $state) => $q->where('trips.state', $state))
            ->when($filters['asset'] ?? null, fn (Builder $q, string $id) => $q->where('trips.asset_id', $id))
            ->when($filters['driver'] ?? null, fn (Builder $q, string $id) => $q->where('trips.driver_id', $id))
            ->when($filters['party'] ?? null, fn (Builder $q, string $id) => $q->whereHas('loads', fn ($l) => $l->where('party_id', $id)));
        $term = trim((string) ($filters['q'] ?? ''));

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $digits = '%'.addcslashes(mb_strtolower(strtr($term, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'])), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('trips.route_key like ?', [$like])
            ->orWhereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$digits]))
            ->orWhereHas('loads', fn ($l) => $l->whereRaw('lower(challan_no) like ?', [$digits])->orWhereRaw("lower(coalesce(goods, '')) like ?", [$like])->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))));
    }

    /**
     * Rows of the report.
     *
     * @param  array<string, ?string>  $filters  as query()
     * @return array{rows: list<array<string, mixed>>, sums: array<string, mixed>} sums in paisa; km and tons as numbers
     */
    public static function report(string $businessId, ReportPeriod $period, string $by, array $filters): array
    {
        $trips = self::query($businessId, $filters)->where('trips.state', '!=', Trip::CANCELLED)->whereBetween('trips.from_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->with(['operation', 'asset', 'driver.party', 'loads.party'])->orderByDesc('from_on')->orderByDesc('created_at')->get();
        $money = TripMoney::ofMany($businessId, $trips->map(fn (Trip $t) => (string) $t->getKey())->all());
        $sum = fn (Collection $of) => [
            'trips' => $of->count(), 'km' => (float) $of->sum(fn (Trip $t) => $t->km() ?? 0), 'tons' => (float) $of->sum(fn (Trip $t) => TripLook::tons($t->loads)),
            'income' => (int) $of->sum(fn (Trip $t) => $money[(string) $t->getKey()]['income']), 'cost' => (int) $of->sum(fn (Trip $t) => $money[(string) $t->getKey()]['cost']),
            'profit' => (int) $of->sum(fn (Trip $t) => $money[(string) $t->getKey()]['profit']), 'owed' => (int) $of->sum(fn (Trip $t) => $money[(string) $t->getKey()]['owed']),
            // Only of trips whose km are known.
            'per_km' => TripLook::per((int) $of->filter(fn (Trip $t) => $t->km() !== null)->sum(fn (Trip $t) => $money[(string) $t->getKey()]['profit']), (float) $of->sum(fn (Trip $t) => $t->km() ?? 0)),
        ];

        if ($by === 'trip') {
            $rows = $trips->map(fn (Trip $t) => ['trip' => $t, 'name' => Display::digits($t->code()), 'day' => $t->from_on->toDateString(), 'vehicle' => Vehicles::label($t->asset), 'route' => $t->route_from.' → '.$t->route_to,
                'customer' => $t->loads->map(fn ($l) => (string) $l->party?->name)->unique()->implode(', ')] + $sum(collect([$t])))->all();
        } else {
            $key = match ($by) {
                'vehicle' => fn (Trip $t) => (string) $t->asset_id, 'driver' => fn (Trip $t) => (string) $t->driver_id, default => fn (Trip $t) => $t->route_key
            };
            $name = match ($by) {
                'vehicle' => fn (Trip $t) => Vehicles::label($t->asset), 'driver' => fn (Trip $t) => $t->driver?->displayName() ?? (string) __('trips.no_driver'), default => fn (Trip $t) => $t->route_from.' → '.$t->route_to
            };
            $rows = $trips->groupBy($key)->map(fn (Collection $of) => ['trip' => null, 'name' => $name($of->first())] + $sum($of))->sortByDesc('profit')->values()->all();
        }

        return ['rows' => $rows, 'sums' => $sum($trips)];
    }

    /** @return list<array{key: string, label: string, money?: bool, align?: string, numeric?: bool}> */
    public static function columns(string $by): array
    {
        $word = fn (string $key) => ['key' => $key, 'label' => (string) __('trips.cols.'.$key)];
        $money = fn (string $key) => $word($key) + ['money' => true, 'align' => 'right'];
        $number = fn (string $key) => $word($key) + ['numeric' => true, 'align' => 'right'];
        $name = ['key' => 'name', 'label' => (string) __('trips.by.'.$by)];

        return [...($by === 'trip' ? [$name, $word('day'), $word('vehicle'), $word('route'), $word('customer')] : [$name, $number('trips')]), $number('km'), $number('tons'), $money('income'), $money('cost'), $money('profit'), $money('per_km'), $money('owed')];
    }

    /** One row in words. @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        $words = fn (string $key) => $row[$key] === null ? '—' : Money::signed((int) $row[$key]);

        return array_filter(['name' => $row['name'] ?? null, 'day' => isset($row['day']) ? Display::date(Carbon::parse($row['day'])) : null, 'vehicle' => $row['vehicle'] ?? null, 'route' => $row['route'] ?? null, 'customer' => $row['customer'] ?? null,
        ], fn ($v) => $v !== null) + ['trips' => Display::number($row['trips']), 'km' => $row['km'] > 0 ? Display::quantity($row['km']) : '—', 'tons' => $row['tons'] > 0 ? Display::quantity($row['tons']) : '—',
            'income' => $words('income'), 'cost' => $words('cost'), 'profit' => $words('profit'), 'per_km' => $words('per_km'), 'owed' => $words('owed')];
    }

    /** @param array{rows: list<array<string, mixed>>, sums: array<string, mixed>} $report @param array<string, ?string> $filters */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, array $filters, string $format): Response
    {
        $asset = ($filters['asset'] ?? null) === null ? null : Asset::query()->find($filters['asset']);
        $driver = ($filters['driver'] ?? null) === null ? null : Driver::query()->with('party')->find($filters['driver']);

        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(self::cells(...), $report['rows']), $report['rows'] === [] ? null : ['name' => __('reports.total')] + self::cells($report['sums']), $format, true, array_filter([
            (string) __('trips.fields.asset_id') => $asset === null ? null : Vehicles::label($asset), (string) __('trips.fields.driver_id') => $driver?->displayName(),
        ]));
    }
}
