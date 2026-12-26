<?php

namespace App\Modules\LivestockBooks\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M30.02 Cost of one egg, one litre, one kilo of growth, and feed for one
 * kilo (FCR): only out of what was really written down, and always with what
 * it was worked out from. What is missing is said, never filled in.
 *
 *  - Egg and litre: all costs of the days looked at / good eggs or litres of
 *    the same days.
 *  - Growth of an animal: last weight - first weight; feed and costs of the
 *    days between.
 *  - Growth of a batch, up to the last weighing (up to the last one gone when
 *    none is left): kilos sold, eaten and given + alive x average weight -
 *    kilos at the start. The purchase price (and, of an animal, what buying it cost) is not a cost of growth. A few
 *    eaten or given without a weight count at the average, and that is said.
 *
 * Reads only. Added by hand (batch 25).
 */
final class Facts
{
    /** Kilos in one of these units; feed in others cannot be added up. */
    private const KILOS = ['kg' => 1.0, 'কেজি' => 1.0, 'g' => 0.001, 'gm' => 0.001, 'gram' => 0.001, 'গ্রাম' => 0.001, 'maund' => 40.0, 'মণ' => 40.0, 'ton' => 1000.0, 'টন' => 1000.0, 'quintal' => 100.0, 'কুই' => 100.0];

    /**
     * @param  array<string, int>  $money  of UnitMoney for the same days
     * @return array{facts: list<array{key: string, value: string, from: list<string>}>, needs: list<string>}
     */
    public static function of(Business $business, LivestockUnit $unit, ?LivestockBatch $batch, array $money, ?string $from, string $to): array
    {
        if ($batch === null && ! $unit->isAnimal()) {
            return ['facts' => [], 'needs' => []];
        }

        $rows = DB::table('livestock_records')->where($batch !== null ? 'livestock_batch_id' : 'livestock_unit_id', ($batch ?? $unit)->getKey())->whereNull('cancelled_at')
            ->whereIn('kind', ['in', 'out', 'death', 'birth', 'count', 'feed', 'weight', 'milk', 'eggs'])->orderBy('done_on')->orderBy('created_at')
            ->get(['kind', 'why', 'done_on', 'heads', 'qty', 'unit', 'livestock_batch_kind_id'])
            ->each(function (object $r) {
                $r->day = substr((string) $r->done_on, 0, 10);
                $r->qty = $r->qty === null ? null : (float) $r->qty;
            });
        $facts = [];

        foreach (['eggs' => 'egg', 'milk' => 'litre'] as $kind => $key) {
            $n = (float) $rows->where('kind', $kind)->filter(fn (object $r) => $r->day <= $to && ($from === null || $r->day >= $from))->sum('qty');

            if ($n > 0 && $money['cost'] > 0) {
                $facts[] = ['key' => $key, 'value' => Money::show((int) round($money['cost'] / $n)), 'from' => [self::said($key, ['cost' => Money::show($money['cost']), 'n' => self::number($n)])]];
            }
        }

        $growth = $batch === null ? self::animal($unit, $rows) : self::batch($unit, $batch, $rows);

        if (isset($growth['need'])) {
            // Nobody asks for the weight of a cow kept for milk or of hens kept for eggs.
            return ['facts' => $facts, 'needs' => $facts === [] || $rows->where('kind', 'weight')->isNotEmpty() ? [(string) __('livestock_books.facts_need.'.$growth['need'])] : []];
        }

        $needs = [];
        $spent = UnitMoney::of($business, $growth['from'], $growth['to'])[$batch !== null ? 'b-'.$batch->getKey() : 'u-'.$unit->getKey()] ?? UnitMoney::NONE;
        $cost = $spent['cost'] - $spent['bought'] - ($batch === null ? self::buyingCosts($business, $unit, $growth['from'], $growth['to']) : 0);
        $kg = ['kg' => self::number($growth['kg']), 'from' => self::day($growth['from'] ?? $batch->operation->starts_on->toDateString()), 'to' => self::day($growth['to'])];

        if ($cost > 0) {
            $facts[] = ['key' => 'kg', 'value' => Money::show((int) round($cost / $growth['kg'])), 'from' => [self::said('kg', $kg + ['cost' => Money::show($cost)]), ...$growth['said']]];
        }

        $feed = $rows->where('kind', 'feed')->filter(fn (object $r) => $r->day <= $growth['to'] && ($growth['from'] === null || $r->day >= $growth['from']));
        $kilos = 0.0;
        $known = true;

        foreach ($feed as $row) {
            $one = self::kilos($row->unit, $row->qty);
            $known = $known && $one !== null;
            $kilos += (float) $one;
        }

        if ($feed->isEmpty() || ! $known || $kilos <= 0) {
            $needs[] = (string) __('livestock_books.facts_need.'.($feed->isEmpty() ? 'feed' : 'feed_kg'));
        } else {
            $facts[] = ['key' => 'fcr', 'value' => Display::quantity(round($kilos / $growth['kg'], 2)).' '.__('livestock_books.units.kg'), 'from' => [self::said('fcr', $kg + ['feed' => self::number($kilos)]), ...$growth['said']]];
        }

        return ['facts' => $facts, 'needs' => $needs];
    }

    /**
     * Birds or animals of a group that were eaten or given away without a
     * weight count at the average of those sold by weight, else at the last
     * weighing; the page says so. A sale without a weight stays without one.
     *
     * @param  Collection<int, object>  $gone  records 'out' with why, heads and qty
     * @return array{rows: Collection<int, object>, n: int, avg: float} n: how many were counted that way
     */
    public static function withoutWeight(Collection $gone, ?float $last): array
    {
        $sold = $gone->filter(fn (object $r) => $r->why === 'sold' && (float) $r->qty > 0);
        $heads = abs((int) $sold->sum('heads'));
        $avg = (float) ($heads > 0 ? $sold->sum('qty') / $heads : $last);
        $bare = $gone->filter(fn (object $r) => $r->qty === null && $r->why !== 'sold');

        if ($avg <= 0 || $bare->isEmpty()) {
            return ['rows' => $gone, 'n' => 0, 'avg' => 0.0];
        }

        return ['rows' => $gone->map(fn (object $r) => $r->qty === null && $r->why !== 'sold' ? (object) (['qty' => abs((int) $r->heads) * $avg] + (array) $r) : $r), 'n' => abs((int) $bare->sum('heads')), 'avg' => $avg];
    }

    /** So much of this unit in kilos; null when it is not a weight or not known. */
    public static function kilos(?string $unit, string|float|null $qty): ?float
    {
        $one = self::KILOS[mb_strtolower(trim((string) $unit))] ?? null;

        return $one === null || $qty === null ? null : (float) $qty * $one;
    }

    // ------------------------------------------------------------------ steps

    /** @param Collection<int, object> $rows @return array{need?: string, kg?: float, from?: string, to?: string, said?: list<string>} */
    private static function animal(LivestockUnit $unit, Collection $rows): array
    {
        // Weighed at buying and selling counts too.
        $trades = LivestockTradeLine::query()->withoutGlobalScope('business')->where('what', LivestockTradeLine::HEADS)->whereNotNull('qty')
            ->join('livestock_trades as t', 't.id', '=', 'livestock_trade_lines.livestock_trade_id')->where('t.livestock_unit_id', $unit->getKey())->whereIn('t.kind', [LivestockTrade::BUY, LivestockTrade::SALE])->whereNull('t.undone_at')
            ->toBase()->get(['t.kind', 't.done_on', 'livestock_trade_lines.qty'])->map(fn (object $r) => (object) ['kind' => $r->kind, 'day' => substr((string) $r->done_on, 0, 10), 'qty' => (float) $r->qty]);
        // Batch 36 (M59.01): a fattening farm keeps the first weight at the animal; it stands in place of the one of buying.
        $first = DB::table('fat_animals')->where('livestock_unit_id', $unit->getKey())->value('bought_kg');

        if ($first !== null) {
            $trades = $trades->reject(fn (object $r) => $r->kind === LivestockTrade::BUY)->push((object) ['kind' => LivestockTrade::BUY, 'day' => $unit->got_on->toDateString(), 'qty' => (float) $first]);
        }

        $weights = $rows->where('kind', 'weight')->whereNotNull('qty')->map(fn (object $r) => (object) ['day' => $r->day, 'qty' => $r->qty])->concat($trades)->sortBy('day')->values();
        $first = $weights->first();
        $last = $weights->last();

        if ($first === null || $first->day === $last->day || $last->qty <= $first->qty) {
            return ['need' => 'weight'];
        }

        return ['kg' => $last->qty - $first->qty, 'from' => $first->day, 'to' => $last->day,
            'said' => [self::said('growth_animal', ['first' => self::number($first->qty), 'first_day' => self::day($first->day), 'last' => self::number($last->qty), 'last_day' => self::day($last->day)])]];
    }

    /** @param Collection<int, object> $rows @return array{need?: string, kg?: float, from?: ?string, to?: string, said?: list<string>} */
    private static function batch(LivestockUnit $unit, LivestockBatch $batch, Collection $rows): array
    {
        $heads = $rows->filter(fn (object $r) => (int) $r->heads !== 0);
        $weights = $rows->where('kind', 'weight')->whereNotNull('qty');
        $to = $heads->sum('heads') > 0 ? $weights->last()?->day : $rows->last()?->day;

        if ($to === null) {
            return ['need' => $rows->isEmpty() ? 'weight' : 'now'];
        }

        $rows = $rows->filter(fn (object $r) => $r->day <= $to);
        $gone = $rows->where('kind', 'out')->whereIn('why', ['sold', 'home', 'given']);
        $filled = $unit->isPond() ? ['rows' => $gone, 'n' => 0, 'avg' => 0.0] : self::withoutWeight($gone, $rows->where('kind', 'weight')->whereNotNull('qty')->last()?->qty);
        $gone = $filled['rows'];

        if ($gone->contains(fn (object $r) => $r->qty === null)) {
            return ['need' => 'out_kg'];
        }

        // Kilos at the start: as written when they came, else a weighing of the first days.
        $start = 0.0;
        $limit = CarbonImmutable::parse($batch->operation->starts_on)->addDays((int) LivestockBooksSettings::get('start_days'))->toDateString();

        $noKilos = $rows->where('kind', 'in')->whereNull('qty');
        $paid = $noKilos->isEmpty() ? null : self::paidFor($batch);

        if ($paid !== null && ($unit->isPond() || (int) $paid->heads === (int) $noKilos->sum('heads'))) {
            // They were counted when the batch began; the weight was written with the money.
            $start += (float) $paid->qty;
            $rows = $rows->reject(fn (object $r) => $r->kind === 'in' && $r->qty === null && $noKilos->contains($r))->concat($noKilos->map(fn (object $r) => (object) (['qty' => 0.0] + (array) $r)))->values();
        }

        foreach ($rows->where('kind', 'in') as $in) {
            $early = $weights->first(fn (object $w) => $w->day <= max($limit, $in->day) && ($w->livestock_batch_kind_id === null || $w->livestock_batch_kind_id === $in->livestock_batch_kind_id));

            if ($in->qty === null && $early === null) {
                return ['need' => 'start'];
            }

            $start += $in->qty ?? (int) $in->heads * $early->qty;
        }

        // Kilos now: every kind with its own last weight.
        $now = 0.0;
        $alive = 0;

        foreach ($rows->groupBy(fn (object $r) => (string) $r->livestock_batch_kind_id) as $kind => $mine) {
            $n = (int) $mine->sum('heads');

            if ($n <= 0) {
                continue;
            }

            $weight = $rows->where('kind', 'weight')->whereNotNull('qty')->last(fn (object $w) => $w->livestock_batch_kind_id === null || (string) $w->livestock_batch_kind_id === $kind);

            if ($weight === null) {
                return ['need' => 'now'];
            }

            $alive += $n;
            $now += $n * $weight->qty;
        }

        $out = (float) $gone->sum('qty');
        $kg = $out + $now - $start;

        if ($kg <= 0) {
            return ['need' => 'weight'];
        }

        $said = $alive > 0
            ? self::said('growth_batch', ['day' => self::day($to), 'out' => self::number($out), 'now' => self::number($now), 'n' => Display::number($alive), 'avg' => self::number($now / $alive), 'start' => self::number($start)])
            : self::said('growth_out', ['out' => self::number($out), 'start' => self::number($start)]);

        return ['kg' => $kg, 'from' => null, 'to' => $to, 'said' => array_values(array_filter([$said, $filled['n'] > 0 ? self::said('no_weight', ['n' => Display::number($filled['n']), 'avg' => self::number($filled['avg'])]) : null, $unit->isPond() && $alive > 0 ? self::said('estimate') : null]))];
    }

    /** Heads and kilos of purchases of heads that were in the number already; null when a weight is missing. */
    private static function paidFor(LivestockBatch $batch): ?object
    {
        $sum = DB::table('livestock_trade_lines as l')->join('livestock_trades as t', 't.id', '=', 'l.livestock_trade_id')->where('t.livestock_batch_id', $batch->getKey())->where('t.kind', LivestockTrade::BUY)->whereNull('t.undone_at')->whereNull('l.livestock_record_id')
            ->selectRaw('sum(l.heads) as heads, sum(l.qty) as qty, count(*) as n, count(l.qty) as weighed')->first();

        return (int) $sum->n > 0 && (int) $sum->n === (int) $sum->weighed ? $sum : null;
    }

    /** Toll, broker and carriage of buying an animal: like its price no cost of growth, so this page and that of fattening say the same (batch 36). */
    private static function buyingCosts(Business $business, LivestockUnit $unit, string $from, string $to): int
    {
        return (int) DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('ll.business_id', $business->getKey())->where('ll.asset_id', $unit->asset_id)->whereNull('ll.operation_id')->whereBetween('ll.entry_date', [$from, $to])->where('ll.is_closing', false)
            ->where('v.voucher_type', 'livestock_purchase')->where('a.account_type', 'expense')->where('a.code', '!=', LivestockBooksSettings::BOUGHT)->selectRaw('coalesce(sum(ll.debit) - sum(ll.credit), 0) as paisa')->value('paisa');
    }

    private static function day(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }

    private static function number(float $n): string
    {
        return Display::quantity(round($n, 2));
    }

    /** @param array<string, string> $values */
    private static function said(string $key, array $values = []): string
    {
        return (string) __('livestock_books.facts_from.'.$key, $values);
    }
}
