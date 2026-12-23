<?php

namespace App\Modules\DriverLedger\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Support\Arrears;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\DailyDeposits\Support\Roster;
use App\Modules\Drivers\Models\Driver;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M38.06 The report of dues: every driver with what is owed now, by how old
 * it is (Arrears: money pays the oldest due first), the last deposit, and on
 * how many of the last 30 days that are over the whole due came in. A day
 * the vehicle stood, or whose due was let off, is not one of them; a day
 * covered by money paid ahead was paid. The ages of a driver always add up
 * to what the books say he owes. Reads only. In paisa. Added by hand (batch 24).
 */
final class DriverDues
{
    public const FILTERS = ['owes', 'old', 'ahead', 'left', 'all'];

    /** @return list<array{driver: string, party: string, name: string, left: bool, vehicle: string, due: int, ages: list<int>, last_day: ?string, last: int, full: int, days: int}> who owes most first */
    public static function rows(Business $business): array
    {
        $id = (string) $business->getKey();
        $drivers = Driver::query()->withoutGlobalScope('business')->where('business_id', $id)->with('party')->get()->filter(fn (Driver $d) => $d->party !== null);
        $people = $drivers->map(fn (Driver $d) => (string) $d->party_id)->values()->all();

        if ($people === []) {
            return [];
        }

        $due = DriverMoney::dues($id, $people);
        $parts = Arrears::of($id, array_values(array_filter($people, fn ($p) => $due[$p] > 0)));
        $last = self::last($id, $people);
        $full = self::full($id, $people);
        $vehicles = self::vehicles($id, $people);

        $rows = $drivers->map(function (Driver $d) use ($due, $parts, $last, $full, $vehicles) {
            $p = (string) $d->party_id;

            return ['driver' => (string) $d->getKey(), 'party' => $p, 'name' => $d->displayName(), 'left' => $d->isLeft(), 'vehicle' => $vehicles[$p] ?? '', 'due' => $due[$p], 'ages' => self::ages($parts[$p] ?? []),
                'last_day' => $last[$p]['day'] ?? null, 'last' => $last[$p]['paisa'] ?? 0, 'full' => $full[$p]['full'] ?? 0, 'days' => $full[$p]['days'] ?? 0];
        })->values()->all();

        usort($rows, fn ($a, $b) => [$b['due'], $a['name']] <=> [$a['due'], $b['name']]);

        return $rows;
    }

    /**
     * owes: something; old: something older than 30 days; ahead: paid more than was due; left: who left and still owes or has money here.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function only(array $rows, string $show, string $words): array
    {
        $plain = fn (string $s) => mb_strtolower((string) preg_replace('/[\s\-]+/u', '', (string) BanglaInput::digits($s)));
        $words = $plain($words);

        return array_values(array_filter($rows, fn ($r) => match ($show) {
            'owes' => $r['due'] > 0,
            'old' => $r['ages'][2] + $r['ages'][3] > 0,
            'ahead' => $r['due'] < 0,
            'left' => $r['left'] && $r['due'] !== 0,
            // Who left and is square is no news.
            default => ! $r['left'] || $r['due'] !== 0,
        } && ($words === '' || str_contains($plain($r['name'].' '.$r['vehicle']), $words))));
    }

    /** @param list<array<string, mixed>> $rows @return array{due: int, ages: list<int>, ahead: int, owing: int} */
    public static function sums(array $rows): array
    {
        $ages = [0, 0, 0, 0];

        foreach ($rows as $r) {
            foreach ($r['ages'] as $i => $paisa) {
                $ages[$i] += $paisa;
            }
        }

        return ['due' => array_sum(array_map(fn ($r) => max(0, $r['due']), $rows)), 'ages' => $ages, 'ahead' => array_sum(array_map(fn ($r) => max(0, -$r['due']), $rows)), 'owing' => count(array_filter($rows, fn ($r) => $r['due'] > 0))];
    }

    /** What is left of the dues by age: 0 to 7 days, 8 to 30, 31 to 90, older. @param list<array{day: string, left: int}> $parts @return list<int> */
    public static function ages(array $parts): array
    {
        $today = CarbonImmutable::parse(DailySettings::today());
        [$a, $b, $c] = (array) LedgerSettings::get('ages');
        $out = [0, 0, 0, 0];

        foreach ($parts as $part) {
            $old = (int) CarbonImmutable::parse($part['day'])->diffInDays($today);
            $out[match (true) {
                $old <= $a => 0,
                $old <= $b => 1,
                $old <= $c => 2,
                default => 3,
            }] += $part['left'];
        }

        return $out;
    }

    /** The last day with money, and how much came that day. @param list<string> $people @return array<string, array{day: string, paisa: int}> */
    private static function last(string $id, array $people): array
    {
        $days = DailyDeposit::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('party_id', $people)->live()->groupBy('party_id', 'day')
            ->selectRaw('DISTINCT ON (party_id) party_id, day, SUM(amount_paisa) AS paisa')->orderBy('party_id')->orderByDesc('day')->toBase()->get();

        return $days->mapWithKeys(fn (object $d) => [(string) $d->party_id => ['day' => substr((string) $d->day, 0, 10), 'paisa' => (int) $d->paisa]])->all();
    }

    /** @param list<string> $people @return array<string, array{full: int, days: int}> */
    private static function full(string $id, array $people): array
    {
        $today = CarbonImmutable::parse(DailySettings::today());
        [$from, $to] = [$today->subDays((int) LedgerSettings::get('full_days'))->toDateString(), $today->subDay()->toDateString()];

        $days = DB::table('daily_deposit_days as d')->leftJoin('vouchers as v', 'v.id', '=', 'd.due_voucher_id')->where('d.business_id', $id)->whereIn('d.party_id', $people)->whereBetween('d.day', [$from, $to])->where('d.state', '!=', DailyDay::DROPPED)
            ->groupBy('d.party_id', 'd.day')->selectRaw('d.party_id, d.day, COALESCE(SUM(v.total_paisa) FILTER (WHERE v.status = ?), 0) AS due, BOOL_OR(d.mode = ? AND d.state != ?) AS brings', [Voucher::POSTED, DailyDay::VARIABLE, DailyDay::STOOD])->get();

        if ($days->isEmpty()) {
            return [];
        }

        $key = fn (object $r) => $r->party_id.'|'.substr((string) $r->day, 0, 10);
        $in = DailyDeposit::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('party_id', $people)->whereBetween('day', [$from, $to])->live()->groupBy('party_id', 'day')
            ->selectRaw('party_id, day, SUM(amount_paisa) FILTER (WHERE kind = ?) AS due, SUM(amount_paisa) AS paisa', [DailyDeposit::DUE])->toBase()->get()->keyBy($key);
        // Let off or given up of the due of that very day.
        $let = DB::table('daily_let_offs as o')->join('daily_deposit_days as d', 'd.id', '=', 'o.daily_deposit_day_id')->join('vouchers as v', 'v.id', '=', 'o.voucher_id')->where('o.business_id', $id)->whereIn('o.party_id', $people)->whereBetween('d.day', [$from, $to])->where('v.status', Voucher::POSTED)
            ->groupBy('o.party_id', 'd.day')->selectRaw('o.party_id, d.day, SUM(o.amount_paisa) AS paisa')->get()->keyBy($key);
        $stands = self::stands($id, $people, $from, $to);
        $out = [];

        foreach ($days as $day) {
            $party = (string) $day->party_id;
            $came = $in->get($key($day));
            $due = (int) $day->due - (int) ($let->get($key($day))?->paisa ?? 0);

            // It stood, had no due, or nothing of the due was left to pay.
            if ($due <= 0 && ! $day->brings) {
                continue;
            }

            $out[$party] ??= ['full' => 0, 'days' => 0];
            $out[$party]['days']++;
            $out[$party]['full'] += ($due > 0 ? (int) ($came?->due ?? 0) >= $due || ($stands[$key($day)] ?? 0) <= 0 : (int) ($came?->paisa ?? 0) > 0) ? 1 : 0;
        }

        return $out;
    }

    /** What each owed when each day was over. @param list<string> $people @return array<string, int> "party|day" => paisa */
    private static function stands(string $id, array $people, string $from, string $to): array
    {
        $balance = DriverMoney::before($id, $people, $from);
        $nets = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $id)->whereIn('l.party_id', $people)->where('a.code', DailySettings::DUE_ACCOUNT)->whereBetween('l.entry_date', [$from, $to])
            ->groupBy('l.party_id', 'l.entry_date')->selectRaw('l.party_id, l.entry_date AS day, SUM(l.debit) - SUM(l.credit) AS net')->get()->groupBy('party_id')->map(fn ($g) => $g->mapWithKeys(fn (object $n) => [substr((string) $n->day, 0, 10) => (int) $n->net]));
        $out = [];

        foreach ($people as $party) {
            for ($day = CarbonImmutable::parse($from); ($d = $day->toDateString()) <= $to; $day = $day->addDay()) {
                $balance[$party] += (int) ($nets->get($party)?->get($d) ?? 0);
                $out[$party.'|'.$d] = $balance[$party];
            }
        }

        return $out;
    }

    /** The vehicle of the last day in the list. @param list<string> $people @return array<string, string> */
    private static function vehicles(string $id, array $people): array
    {
        $last = DB::table('daily_deposit_days')->where('business_id', $id)->whereIn('party_id', $people)->where('state', '!=', DailyDay::DROPPED)->selectRaw('DISTINCT ON (party_id) party_id, asset_id')->orderBy('party_id')->orderByDesc('day')->orderByDesc('id')->pluck('asset_id', 'party_id');
        $labels = Asset::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('id', $last->values()->unique())->get()->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => Roster::label($a)]);

        return $last->map(fn ($asset) => (string) ($labels[(string) $asset] ?? ''))->all();
    }
}
