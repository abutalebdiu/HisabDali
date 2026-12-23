<?php

namespace App\Modules\CityBus\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\CityBus\Models\BusRound;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vehicles\Models\VehicleDetail;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M40.03 What the closed sheets of a time say: by bus, day, route or
 * conductor; and the days a bus did not run, with the reason. Tickets for a
 * round only count sheets whose rounds are known, tickets for a seat only
 * buses whose seats are written down. Reads only. Added by hand (batch 26).
 */
final class BusReport
{
    public const KEY = 'transport.city_bus.report';

    public const BY = ['bus', 'day', 'route', 'conductor', 'stood'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, mixed>} */
    public static function of(Business $business, ReportPeriod $period, string $by, ?string $assetId): array
    {
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];

        if ($by === 'stood') {
            return ['rows' => self::stood($business, $from, $to, $assetId), 'sums' => null];
        }

        $sheets = BusSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', BusSheet::CLOSED)->whereBetween('day', [$from, $to])->when($assetId, fn ($q, $id) => $q->where('asset_id', $id))
            ->with(['asset', 'conductor:id,name', 'driver.party', 'rounds.busRoute', 'tickets', 'costs'])->orderByDesc('day')->orderBy('asset_id')->orderBy('shift')->get();
        $seats = VehicleDetail::query()->withoutGlobalScope('business')->whereIn('id', $sheets->pluck('asset_id')->unique()->all())->whereNotNull('seats')->pluck('seats', 'id')->map(fn ($n) => (int) $n)->all();
        $facts = $sheets->map(fn (BusSheet $s) => self::sheet($s, $seats));

        if ($by === 'route') {
            $rows = $sheets->flatMap(fn (BusSheet $s) => self::byRoute($s, $seats));

            return ['rows' => $rows->groupBy('key')->map(fn (Collection $of) => ['name' => $of->first()['name'], 'sheet' => null] + self::add($of))->sortByDesc('tickets')->values()->all(), 'sums' => self::add($rows)];
        }

        $rows = match ($by) {
            'day' => $facts->map(fn (array $f) => ['name' => Display::date(CarbonImmutable::parse($f['day'])).' · '.$f['bus'].($f['shift'] === 'full' ? '' : ' · '.__('city_bus.shifts.'.$f['shift']))] + self::add(collect([$f])) + ['sheet' => $f['sheet']]),
            'conductor' => $facts->groupBy('who')->map(fn (Collection $of) => ['name' => $of->first()['who_name'], 'sheet' => null] + self::add($of))->sortByDesc('short'),
            default => $facts->groupBy('asset')->map(fn (Collection $of) => ['name' => $of->first()['bus'], 'sheet' => null] + self::add($of))->sortByDesc('net'),
        };

        return ['rows' => $rows->values()->all(), 'sums' => self::add($facts)];
    }

    /** @return list<array{key: string, label: string, money?: bool, align?: string, numeric?: bool}> */
    public static function columns(string $by): array
    {
        $word = fn (string $key) => ['key' => $key, 'label' => (string) __('city_bus.cols.'.$key)];
        $money = fn (string $key) => $word($key) + ['money' => true, 'align' => 'right'];
        $number = fn (string $key) => $word($key) + ['numeric' => true, 'align' => 'right'];
        $name = ['key' => 'name', 'label' => (string) __('city_bus.by.'.$by)];

        return match ($by) {
            'stood' => [['key' => 'name', 'label' => (string) __('city_bus.fields.day')], $word('bus'), $word('why'), $word('note')],
            'route' => [$name, $number('rounds'), $number('count'), $money('tickets'), $money('per_round'), $number('per_seat')],
            'conductor' => [$name, $number('days'), $number('rounds'), $number('count'), $money('tickets'), $number('short_days'), $money('short'), $money('over')],
            default => [$name, ...($by === 'bus' ? [$number('days')] : []), $number('rounds'), $number('count'), $money('tickets'), $money('per_round'), $number('per_seat'), $money('costs'), $money('net'), $money('short')],
        };
    }

    /** @param array<string, mixed> $r @return array<string, string> */
    public static function cells(array $r): array
    {
        if (array_key_exists('why', $r)) {
            return ['name' => $r['name'], 'bus' => $r['bus'], 'why' => $r['why'], 'note' => (string) $r['note']];
        }

        $none = fn (int $n) => $n === 0 ? '—' : Display::number($n);

        return (isset($r['name']) ? ['name' => $r['name']] : []) + ['days' => Display::number($r['days']), 'rounds' => $none($r['rounds']), 'count' => $none($r['count']), 'tickets' => Money::signed($r['tickets']), 'costs' => Money::signed($r['costs']), 'net' => Money::signed($r['net']),
            'per_round' => $r['known_rounds'] === 0 ? '—' : Money::signed(intdiv($r['round_money'], $r['known_rounds'])), 'per_seat' => $r['seats'] === 0 ? '—' : Display::number(round($r['seat_count'] / $r['seats'], 2)),
            'short_days' => $none($r['short_days']), 'short' => $r['short'] === 0 ? '—' : Money::signed($r['short']), 'over' => $r['over'] === 0 ? '—' : Money::signed($r['over'])];
    }

    /** @param array<string, int> $seats @return array<string, mixed> */
    private static function sheet(BusSheet $s, array $seats): array
    {
        $m = SheetMath::of($s);
        $who = $s->conductor?->name ?? $s->driver?->displayName();

        return ['sheet' => (string) $s->getKey(), 'day' => $s->day->toDateString(), 'asset' => (string) $s->asset_id, 'bus' => Vehicles::label($s->asset), 'shift' => $s->shift, 'who' => (string) $s->cashParty(), 'who_name' => $who ?? (string) __('city_bus.nobody'),
            'days' => 1, 'costs' => $m['costs'], 'net' => $m['tickets'] - $m['costs'], 'short' => max(0, -(int) $s->diff_paisa), 'over' => $m['expected'] < 0 ? 0 : max(0, (int) $s->diff_paisa), 'short_days' => (int) $s->diff_paisa < 0 ? 1 : 0] + self::counts($m['rounds'], $m['count'], $m['tickets'], $seats[(string) $s->asset_id] ?? 0);
    }

    /** @param array<string, int> $seats @return list<array<string, mixed>> */
    private static function byRoute(BusSheet $s, array $seats): array
    {
        $none = ['days' => 1, 'costs' => 0, 'net' => 0, 'short' => 0, 'over' => 0, 'short_days' => 0];
        $seat = $seats[(string) $s->asset_id] ?? 0;
        $rows = $s->rounds->map(function (BusRound $r) use ($s, $none, $seat) {
            $of = $s->tickets->where('bus_round_id', $r->getKey());

            return ['key' => (string) $r->bus_route_id, 'name' => $r->busRoute?->name ?? (string) __('city_bus.no_route')] + $none + self::counts(1, (int) $of->sum('count'), (int) $of->sum('amount_paisa'), $seat);
        })->all();
        $rest = $s->tickets->whereNull('bus_round_id');

        // Of the whole day: nobody wrote on which route, and with rounds of its own it is no round more.
        return $rest->isEmpty() ? $rows : [...$rows, ['key' => '', 'name' => (string) __('city_bus.no_route')] + $none + self::counts($s->rounds->isEmpty() ? (int) $s->rounds_typed : 0, (int) $rest->sum('count'), (int) $rest->sum('amount_paisa'), $seat)];
    }

    /** @return array<string, int> seats = seats offered on all rounds with a count of tickets */
    private static function counts(int $rounds, int $count, int $money, int $seat): array
    {
        $seated = $rounds > 0 && $count > 0 && $seat > 0;

        return ['rounds' => $rounds, 'count' => $count, 'tickets' => $money, 'known_rounds' => $rounds, 'round_money' => $rounds > 0 ? $money : 0, 'seats' => $seated ? $rounds * $seat : 0, 'seat_count' => $seated ? $count : 0];
    }

    /** @return array<string, int> */
    private static function add(Collection $of): array
    {
        $out = [];

        foreach (['days', 'rounds', 'count', 'tickets', 'known_rounds', 'round_money', 'seats', 'seat_count', 'costs', 'net', 'short', 'over', 'short_days'] as $key) {
            $out[$key] = (int) $of->sum($key);
        }

        return $out;
    }

    /** Days a bus stood, and days in between nobody wrote anything for. @return list<array<string, mixed>> */
    private static function stood(Business $business, string $from, string $to, ?string $assetId): array
    {
        $yesterday = CarbonImmutable::parse(BusSettings::today())->subDay()->toDateString();
        $sheets = BusSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereBetween('day', [$from, $to])->when($assetId, fn ($q, $id) => $q->where('asset_id', $id))->with('asset')->orderBy('day')->get();
        $firsts = BusSheet::query()->withoutGlobalScope('business')->whereIn('asset_id', $sheets->pluck('asset_id')->unique()->all())->groupBy('asset_id')->selectRaw('asset_id, min(day) as day')->pluck('day', 'asset_id');
        $rows = [];

        foreach ($sheets->groupBy(fn (BusSheet $s) => (string) $s->asset_id) as $id => $of) {
            /** @var Asset $asset */
            $asset = $of->first()->asset;
            $bus = Vehicles::label($asset);
            $has = [];

            foreach ($of as $s) {
                $has[$s->day->toDateString()] = true;

                if ($s->state === BusSheet::STOOD) {
                    $rows[] = ['at' => $s->day->toDateString(), 'name' => Display::date($s->day), 'bus' => $bus, 'why' => (string) __('city_bus.reasons.'.$s->stood_reason), 'note' => $s->note, 'sheet' => (string) $s->getKey()];
                }
            }

            $end = min($to, $yesterday, $asset->isActive() || $asset->status_on === null ? $yesterday : $asset->status_on->toDateString());

            for ($day = CarbonImmutable::parse(max($from, substr((string) $firsts[$id], 0, 10))); $day->toDateString() <= $end; $day = $day->addDay()) {
                if (! isset($has[$day->toDateString()])) {
                    $rows[] = ['at' => $day->toDateString(), 'name' => Display::date($day), 'bus' => $bus, 'why' => (string) __('city_bus.not_written'), 'note' => null, 'sheet' => null];
                }
            }
        }

        usort($rows, fn (array $a, array $b) => [$b['at'], $a['bus']] <=> [$a['at'], $b['bus']]);

        return $rows;
    }
}
