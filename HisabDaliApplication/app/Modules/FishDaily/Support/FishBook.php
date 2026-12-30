<?php

namespace App\Modules\FishDaily\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Items\Models\Item;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\StockPick;
use App\Modules\LivestockBooks\Support\Facts;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M85.03 What went into the ponds between two days: feed by name in kilos and
 * bags, medicine, lime and fertiliser, deaths and weights, by cycle, by pond
 * without fish and by month; with the money when the caller may show it. Out
 * of the records and the papers of costs that stand. Reads only; no feed
 * conversion and no profit (that is M85.06). Added by hand (batch 47).
 */
final class FishBook
{
    public const KEY = 'agri.livestock.fish_days';

    /** Parts of the money. */
    public const MONEY = ['feed', 'care', 'other'];

    /**
     * @param  LivestockBatch|null  $only  one cycle, with what was said to be for it before the fish came
     * @return array{rows: list<array<string, mixed>>, goods: list<array<string, mixed>>, months: array<string, array<string, mixed>>, sum: array<string, mixed>}
     *                                                                                                                                                         rows: {batch: ?LivestockBatch, name, feed, bags, other (unit => qty), care (list of words), dead, weight (list), money}
     */
    public static function of(Business $business, string $from, string $to, ?LivestockBatch $only = null): array
    {
        $cycles = $only !== null ? collect([$only]) : Ponds::cycles($business);
        $byId = $cycles->keyBy(fn (LivestockBatch $b) => (string) $b->getKey());
        $before = $only === null ? null : BeforeFish::of($only);
        $ponds = DB::table('livestock_units as u')->join('assets as a', 'a.id', '=', 'u.asset_id')->where('u.business_id', $business->getKey())->where('u.form', 'pond')->pluck('a.name', 'u.id');
        $records = DB::table('livestock_records')->where('business_id', $business->getKey())->whereIn('livestock_unit_id', $ponds->keys())->whereNull('cancelled_at')->whereIn('kind', ['feed', 'treatment', 'water', 'death'])
            ->when($only === null, fn ($q) => $q->whereBetween('done_on', [$from, $to]), fn ($q) => $q->where(fn ($w) => $w->where(fn ($h) => $h->where('livestock_batch_id', $only->getKey())->whereBetween('done_on', [$from, $to]))->orWhereIn('id', $before['records']->pluck('id')->all())))
            ->orderBy('done_on')->orderBy('created_at')->get(['livestock_unit_id', 'livestock_batch_id', 'kind', 'why', 'done_on', 'heads', 'qty', 'unit', 'cost_paisa', 'details']);
        $bag = FarmChoices::of($business)['bag_kg'];
        $packs = self::packs($business);
        $rows = $goods = $months = [];
        $key = fn (?string $batch, string $unit) => $batch !== null ? 'b-'.$batch : ($only !== null ? 'b-'.$only->getKey() : 'u-'.$unit);
        $open = function (string $k, string $month) use (&$rows, &$months) {
            $rows[$k] ??= self::blank();
            $months[$month] ??= self::blank();
        };

        foreach ($records as $r) {
            $k = $key($r->livestock_batch_id, (string) $r->livestock_unit_id);
            $month = substr((string) $r->done_on, 0, 7);
            $open($k, $month);
            $details = (array) json_decode((string) $r->details, true);

            if ($r->kind === 'death') {
                foreach ([&$rows[$k], &$months[$month]] as &$at) {
                    $at['dead'] += abs((int) $r->heads);
                }
                unset($at);

                continue;
            }

            $what = $r->kind === 'feed' ? 'feed' : Care::what($r);
            $name = trim((string) ($details['name'] ?? ''));
            $kg = $r->kind === 'feed' ? Feed::kilos($r, $bag) : Facts::kilos($r->unit, $r->qty);
            $bags = $r->kind === 'feed' && $kg !== null && ($size = $packs[$name] ?? $bag) ? $kg / $size : null;
            $money = $r->kind === 'feed' ? 'feed' : 'care';
            $unit = $kg !== null ? 'kg' : (string) $r->unit;

            foreach ([&$rows[$k], &$months[$month]] as &$at) {
                $at['money'][$money] += (int) $r->cost_paisa;

                if ($r->kind === 'feed') {
                    $kg !== null ? $at['feed'] += $kg : $at['other'][$unit] = ($at['other'][$unit] ?? 0) + (float) $r->qty;
                    $at['bags'] += (float) $bags;
                } else {
                    $at['care'][$what][$name][$unit] = ($at['care'][$what][$name][$unit] ?? 0) + ($kg ?? (float) $r->qty);
                }
            }
            unset($at);

            $g = $what.'|'.$name.'|'.$unit;
            $goods[$g] ??= ['what' => $what, 'name' => $name, 'unit' => $unit, 'qty' => 0.0, 'bags' => 0.0, 'times' => 0, 'paisa' => 0];
            $goods[$g]['qty'] += $kg ?? (float) $r->qty;
            $goods[$g]['bags'] += (float) $bags;
            $goods[$g]['times']++;
            $goods[$g]['paisa'] += (int) $r->cost_paisa;
        }

        foreach (self::costs($business, $from, $to, $only, $before) as $c) {
            $open($c->key, $month = substr($c->day, 0, 7));
            $rows[$c->key]['money']['other'] += $c->paisa;
            $months[$month]['money']['other'] += $c->paisa;
        }

        $weights = Weighings::of($cycles->filter(fn (LivestockBatch $b) => isset($rows['b-'.$b->getKey()]) || ($b->isRunning() && $b->operation->starts_on->toDateString() <= $to)));
        $out = [];

        // Running cycles stand here also when nothing was written; then those that are over, and ponds without fish.
        foreach ($cycles as $b) {
            $id = (string) $b->getKey();

            if (isset($rows['b-'.$id]) || isset($weights[$id]) || $only !== null || ($b->isRunning() && $b->operation->starts_on->toDateString() <= $to)) {
                $out[] = ['batch' => $b, 'name' => Ponds::name($b), 'weight' => $weights[$id] ?? []] + ($rows['b-'.$id] ?? self::blank());
            }
        }
        foreach ($ponds as $id => $name) {
            isset($rows['u-'.$id]) && $out[] = ['batch' => null, 'name' => (string) __('fish_daily.report.no_fish', ['pond' => $name]), 'weight' => []] + $rows['u-'.$id];
        }

        ksort($months);
        usort($goods, fn (array $a, array $b) => [array_search($a['what'], ['feed', ...Care::WHAT], true), -$a['qty']] <=> [array_search($b['what'], ['feed', ...Care::WHAT], true), -$b['qty']]);

        return ['rows' => $out, 'goods' => $goods, 'months' => $months, 'sum' => [
            'feed' => array_sum(array_column($out, 'feed')), 'bags' => array_sum(array_column($out, 'bags')), 'dead' => array_sum(array_column($out, 'dead')),
            'money' => array_combine(self::MONEY, array_map(fn (string $m) => array_sum(array_map(fn (array $r) => $r['money'][$m], $out)), self::MONEY)),
        ]];
    }

    /** Kilos of feed that went into these cycles until now. @param list<string> $batchIds @return array<string, float> by cycle */
    public static function kilos(Business $business, array $batchIds): array
    {
        $bag = FarmChoices::of($business)['bag_kg'];

        return DB::table('livestock_records')->where('business_id', $business->getKey())->whereIn('livestock_batch_id', $batchIds)->whereNull('cancelled_at')->where('kind', 'feed')->get(['livestock_batch_id', 'qty', 'unit', 'details'])
            ->groupBy('livestock_batch_id')->map(fn (Collection $c) => round($c->sum(fn (object $r) => Feed::kilos($r, $bag) ?? 0), 3))->all();
    }

    /** "চুন পাথুরে ১২ কেজি, ইউরিয়া ৫ কেজি" of one kind of care, or of all but medicine. @param array<string, mixed> $row @param list<string> $which */
    public static function careText(array $row, array $which): string
    {
        $out = [];

        foreach ($row['care'] as $what => $names) {
            foreach (in_array($what, $which, true) ? $names : [] as $name => $units) {
                $amounts = array_filter(array_map(fn (float $q, string $u) => $q > 0 ? StockPick::amount(round($q, 3), $u) : '', $units, array_keys($units)));
                $out[] = trim(($name === '' ? (string) __('fish_daily.care.whats.'.$what) : $name).' '.implode(' + ', $amounts));
            }
        }

        return implode(', ', $out);
    }

    /** @param array<string, mixed> $row "৫২ কেজি + ২ আঁটি" */
    public static function feedText(array $row): string
    {
        $parts = $row['feed'] > 0 ? [StockPick::amount(round($row['feed'], 3), 'kg')] : [];

        foreach ($row['other'] as $unit => $qty) {
            $parts[] = StockPick::amount($qty, (string) $unit);
        }

        return implode(' + ', $parts);
    }

    public static function bagsText(float $bags): string
    {
        return $bags > 0 ? Display::quantity(round($bags, 1)) : '';
    }

    /** @param list<array<string, mixed>> $weights */
    public static function weightText(array $weights): string
    {
        return implode(', ', array_map(fn (array $w) => trim($w['kind'].' '.Weighings::text($w['last']['kg'])), $weights));
    }

    /** On paper and in Excel. @param array<string, mixed> $book */
    public static function respond(Business $business, User $user, ReportPeriod $period, array $book, bool $money, ?LivestockBatch $only, string $format): Response
    {
        $keys = ['pond', 'feed', 'bags', 'medicine', 'water', 'dead', 'weight', ...($money ? ['m_feed', 'm_care', 'm_other', 'm_all'] : [])];
        $right = ['feed', 'bags', 'dead', 'm_feed', 'm_care', 'm_other', 'm_all'];
        $sums = fn (array $m) => ['m_feed' => Fmt::money($m['feed']), 'm_care' => Fmt::money($m['care']), 'm_other' => Fmt::money($m['other']), 'm_all' => Fmt::money(array_sum($m))];
        $rows = array_map(fn (array $r) => ['pond' => $r['name'], 'feed' => self::feedText($r), 'bags' => self::bagsText($r['bags']), 'medicine' => self::careText($r, ['medicine']), 'water' => self::careText($r, ['lime', 'fertilizer', 'change', 'other']), 'dead' => $r['dead'] > 0 ? Display::number($r['dead']) : '', 'weight' => self::weightText($r['weight'])] + ($money ? $sums($r['money']) : []), $book['rows']);

        foreach ($book['goods'] as $g) {
            $rows[] = ['pond' => trim(__($g['what'] === 'feed' ? 'livestock.records.feed' : 'fish_daily.care.whats.'.$g['what']).': '.$g['name'], ': '), 'feed' => $g['qty'] > 0 ? StockPick::amount(round($g['qty'], 3), $g['unit']) : '', 'bags' => self::bagsText($g['bags']), 'medicine' => '', 'water' => '', 'dead' => '', 'weight' => ''] + ($money ? ['m_feed' => '', 'm_care' => '', 'm_other' => '', 'm_all' => Fmt::money($g['paisa'])] : []);
        }

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), $period, array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('fish_daily.report.columns.'.$k), 'money' => str_starts_with($k, 'm_'), 'align' => in_array($k, $right, true) ? 'right' : 'left'], $keys), $rows,
            ['pond' => (string) __('fish_daily.report.sum'), 'feed' => self::feedText(['feed' => $book['sum']['feed'], 'other' => []]), 'bags' => self::bagsText($book['sum']['bags']), 'dead' => Display::number($book['sum']['dead'])] + ($money ? $sums($book['sum']['money']) : []), $format, true, $only === null ? [] : [(string) __('fish_daily.fields.batch') => Ponds::name($only)]);
    }

    // ------------------------------------------------------------------ steps

    /** Costs of the page of costs, each with the row it belongs to. @param array{records: Collection, costs: Collection}|null $before @return Collection<int, object> */
    private static function costs(Business $business, string $from, string $to, ?LivestockBatch $only, ?array $before): Collection
    {
        if ($only !== null) {
            return PondCosts::parts($business, fn ($q) => $q->whereRaw('coalesce(l.operation_id, v.operation_id) = ?', [$only->operation_id])->whereBetween('v.voucher_date', [$from, $to]))->concat($before['costs'])->each(fn (object $c) => $c->key = 'b-'.$only->getKey());
        }

        $byOperation = DB::table('livestock_batches')->where('business_id', $business->getKey())->pluck('id', 'operation_id');
        $byAsset = DB::table('livestock_units')->where('business_id', $business->getKey())->pluck('id', 'asset_id');

        return PondCosts::parts($business, fn ($q) => $q->whereBetween('v.voucher_date', [$from, $to]))
            ->each(fn (object $c) => $c->key = $c->operation_id !== null ? 'b-'.$byOperation[$c->operation_id] : (isset($byAsset[$c->asset_id]) ? 'u-'.$byAsset[$c->asset_id] : ''))->filter(fn (object $c) => $c->key !== '')->values();
    }

    /** Kilos in a bag of the goods that are packed in bags. @return array<string, float> by name */
    private static function packs(Business $business): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('pack_factor', '>', 0)->with(['baseUnit', 'packUnit'])->get()->filter(fn (Item $i) => $i->packUnit?->key === 'bag')->mapWithKeys(fn (Item $i) => [(string) $i->name => Facts::kilos($i->baseUnit?->key, (float) $i->pack_factor)])->filter()->all();
    }

    /** @return array<string, mixed> */
    private static function blank(): array
    {
        return ['feed' => 0.0, 'bags' => 0.0, 'other' => [], 'care' => [], 'dead' => 0, 'money' => ['feed' => 0, 'care' => 0, 'other' => 0]];
    }
}
