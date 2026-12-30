<?php

namespace App\Modules\FishProfit\Support;

use App\Models\Business;
use App\Modules\FishCycles\Models\FishMove;
use App\Modules\FishCycles\Support\CycleCards;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishDaily\Support\BeforeFish;
use App\Modules\FishDaily\Support\Care;
use App\Modules\FishDaily\Support\FarmChoices;
use App\Modules\FishDaily\Support\PondCosts;
use App\Modules\FishPonds\Models\FishLeasePond;
use App\Modules\FishPonds\Support\LeaseCost;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\FishSales\Support\Caught;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M85.06 What every cycle of a fish farm cost, how much fish came of its feed,
 * and what was left, all cycles at once because fish that were moved take
 * their cost along.
 *
 *  - Its own papers come out of the ledger (Papers).
 *  - Beside them, each on a line of its own that counts only when it is
 *    ticked (Counted): the lease for its days, what was said to be for it
 *    before and after (BeforeFish), what it had cost before he began here,
 *    the worth of fry of his own.
 *  - A move takes the part of the cost until that day that the moved fish are
 *    of all fish (Weights::share); what one cycle gives the other gets.
 *  - A number that cannot be told is null, and needs says why.
 *
 * Reads only. Added by hand (batch 48).
 */
final class FarmProfit
{
    /** @var array<string, array<string, mixed>> by id of the batch, the newest first */
    public array $cycles = [];

    /** Income and cost of the business until today, each line at one place; linked is part of ponds. @var array<string, array{cost: int, income: int}> */
    public array $books = [];

    /** What names no cycle, by heading. @var list<array{place: string, name: string, cost: int, income: int}> */
    public array $loose = [];

    /** Lease of days without fish, since the first cycle of the pond. @var list<array{pond: string, days: int, paisa: int}> */
    public array $empty = [];

    private string $today;

    /** @var Collection<string, Collection<int, FishLeasePond>> by pond */
    private Collection $leaseRows;

    /** @var array<string, list<array{day: string, paisa: int}>> costs that count, by cycle and day */
    private array $dated = [];

    private function __construct(private readonly Business $business) {}

    public static function of(Business $business): self
    {
        $farm = new self($business);
        $farm->today = FishProfitSettings::today();
        $farm->work();

        return $farm;
    }

    /**
     * If all in the water were sold now for this price of a kilo. Nothing is kept.
     *
     * @param  array<string, mixed>  $cycle  one of $cycles
     * @return array{kg: float, sale: int, left: int, even: ?int}|null without a weight
     */
    public static function ifSold(array $cycle, int $pricePaisa): ?array
    {
        $kg = $cycle['kg']['water'];

        if (! $cycle['running'] || $kg === null || $kg <= 0) {
            return null;
        }

        $sale = (int) round($kg * $pricePaisa);

        return ['kg' => $kg, 'sale' => $sale, 'left' => $cycle['profit'] + $sale, 'even' => $cycle['profit'] < 0 ? (int) ceil(-$cycle['profit'] / $kg) : null];
    }

    // ------------------------------------------------------------------ steps

    private function work(): void
    {
        $papers = Papers::of($this->business, $this->today);
        $batches = Cycles::all($this->business)->keyBy(fn (LivestockBatch $b) => (string) $b->getKey());
        $linked = $this->linked($batches);
        $this->books($papers, $batches, $linked);

        if ($batches->isEmpty()) {
            return;
        }

        $ids = $batches->keys()->map(fn ($id) => (string) $id)->all();
        $byPlace = $papers->groupBy('place');
        $leases = $this->leases($batches);
        $chosen = Counted::all($this->business);
        $usual = Counted::usual();
        $stockings = DB::table('fish_stocking_rows as r')->join('fish_stockings as s', 's.id', '=', 'r.fish_stocking_id')->where('s.business_id', $this->business->getKey())->whereNull('s.undone_at')->get(['s.livestock_batch_id', 's.done_on', 's.origin', 'r.livestock_record_id', 'r.per_kg', 'r.own_value_paisa']);
        $extras = $ticks = [];

        foreach ($batches as $id => $b) {
            $start = $b->operation->starts_on->toDateString();
            $own = $stockings->where('livestock_batch_id', $id)->filter(fn (object $s) => (int) $s->own_value_paisa > 0);
            $extras[$id] = [
                'lease' => $leases[$id] ?? null,
                'linked' => isset($linked[$id]) ? ['paisa' => array_sum(array_column($linked[$id], 'paisa')), 'lines' => $linked[$id]] : null,
                'before' => $b->cycle?->before_paisa ? ['paisa' => (int) $b->cycle->before_paisa] : null,
                'own' => $own->isEmpty() ? null : ['paisa' => (int) $own->sum('own_value_paisa')],
            ];
            $on = $ticks[$id] = $chosen[$id] ?? $usual;

            foreach ($extras[$id] as $line => $extra) {
                $extra === null || $extras[$id][$line]['on'] = $on[$line] ?? false;
            }

            $dated = ($byPlace['b-'.$id] ?? collect())->where('income', false)->map(fn (object $p) => ['day' => $p->day, 'paisa' => $p->paisa])->values()->all();

            if ($extras[$id]['linked']['on'] ?? false) {
                $dated = [...$dated, ...$linked[$id]];
            }
            if ($extras[$id]['before']['on'] ?? false) {
                $dated[] = ['day' => $start, 'paisa' => $extras[$id]['before']['paisa']];
            }
            if ($extras[$id]['own']['on'] ?? false) {
                $dated = [...$dated, ...$own->map(fn (object $s) => ['day' => substr((string) $s->done_on, 0, 10), 'paisa' => (int) $s->own_value_paisa])->values()->all()];
            }

            $this->dated[$id] = $dated;
        }

        $records = DB::table('livestock_records')->whereIn('livestock_batch_id', $ids)->whereNull('cancelled_at')->orderBy('done_on')->orderBy('created_at')
            ->get(['id', 'livestock_batch_id', 'livestock_batch_kind_id', 'kind', 'why', 'done_on', 'heads', 'qty', 'unit', 'details'])->each(fn (object $r) => $r->day = substr((string) $r->done_on, 0, 10))->groupBy('livestock_batch_id');
        $moves = $this->moves($batches, $records, $extras);
        $byRecord = $stockings->whereNotNull('livestock_record_id')->keyBy('livestock_record_id')->all();
        $cards = CycleCards::of($batches->values());
        $caught = Caught::of($this->business, $ids);
        $bag = FarmChoices::of($this->business)['bag_kg'];

        foreach ($batches as $id => $b) {
            $this->cycles[$id] = $this->one($b, $byPlace['b-'.$id] ?? collect(), $extras[$id], $moves[$id] ?? ['in' => [], 'out' => []], $records[$id] ?? collect(), $byRecord, $cards[$id], $caught[$id], $bag) + ['on' => $ticks[$id]];
        }
    }

    /**
     * @param  Collection<int, object>  $papers
     * @param  array<string, array<string, mixed>|null>  $extras
     * @param  array{in: list<array<string, mixed>>, out: list<array<string, mixed>>}  $moves
     * @param  Collection<int, object>  $records
     * @param  array<string, object>  $stockings
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $caught
     * @return array<string, mixed>
     */
    private function one(LivestockBatch $b, Collection $papers, array $extras, array $moves, Collection $records, array $stockings, array $card, array $caught, ?float $bag): array
    {
        $running = $b->isRunning();
        $costs = $papers->where('income', false);
        $parts = array_map(fn (string $part) => (int) $costs->where('part', $part)->sum('paisa'), array_combine(Papers::PARTS, Papers::PARTS));
        $named = $costs->where('part', 'other')->groupBy('heading')->map(fn (Collection $g, string $name) => ['name' => $name, 'paisa' => (int) $g->sum('paisa')])->filter(fn (array $r) => $r['paisa'] !== 0)->sortByDesc('paisa')->values()->all();
        $income = $papers->where('income', true);
        [$in, $out] = [array_sum(array_column($moves['in'], 'paisa')), array_sum(array_column($moves['out'], 'paisa'))];
        $counted = array_sum(array_map(fn (?array $e) => ($e['on'] ?? false) ? $e['paisa'] : 0, $extras));
        $cost = array_sum($parts) + $counted + $in - $out;
        $sold = (int) $income->sum('paisa');
        $left = $sold - $cost;

        $fed = Weights::fed($records, $bag);
        $stocked = Weights::stocked($b, $records, $stockings);
        $own = Weights::own($records);
        $noKg = Weights::caughtWithout($records);
        // Fish still said to be in a cycle that is over are none.
        $alive = $running ? max(0, $card['heads']->alive) : 0;
        $water = $alive < 1 ? 0.0 : ($card['partly'] ? null : $card['water']);
        $moved = array_map(fn (array $list) => ['kg' => round((float) array_sum(array_column($list, 'kg')), 3), 'unknown' => in_array(null, array_column($list, 'kg'), true)], $moves);
        $priced = round($caught['kilos'] - $caught['sent_kg'] - $caught['lost_kg'] - $own, 3);
        $growth = $water === null ? null : round($caught['kilos'] + $water + $moved['out']['kg'] - $stocked['kg'] - $moved['in']['kg'], 3);
        $need = match (true) {
            $fed['unknown'] > 0 && $fed['kg'] > 0 => 'feed_unit',
            $fed['kg'] <= 0 => $fed['unknown'] > 0 || $parts['feed'] > 0 ? 'feed_money' : 'no_feed',
            $noKg > 0 => 'out_kg',
            $water === null => 'water',
            $moved['in']['unknown'] || $moved['out']['unknown'] => 'move_kg',
            $stocked['big_unknown'] > 0 => 'had_kg',
            $growth <= 0 => 'no_growth',
            default => null,
        };
        // While it runs the fish in the water count too.
        $kilos = $noKg > 0 || $water === null ? null : round($caught['kilos'] + $water, 3);
        $size = Ponds::area($b->unit);
        $days = $card['day'];

        return [
            'batch' => $b, 'id' => (string) $b->getKey(), 'name' => Cycles::name($b), 'pond' => (string) $b->unit->asset->name, 'running' => $running, 'from' => $b->operation->starts_on->toDateString(), 'to' => $running ? $this->today : ($b->operation->ends_on?->toDateString() ?? $this->today), 'days' => $days, 'heads' => $card['heads'],
            'parts' => $parts, 'named' => $named, 'papers' => array_sum($parts), 'off' => ['commission' => $caught['commission'], 'kept' => $caught['kept'], 'costs' => $caught['costs']], 'extras' => $extras, 'moves' => $moves, 'moved_in' => $in, 'moved_out' => $out,
            'cost' => $cost, 'fish' => (int) $income->where('part', 'fish')->sum('paisa'), 'rest' => (int) $income->where('part', 'rest')->sum('paisa'), 'income' => $sold, 'profit' => $left,
            'kg' => ['caught' => $caught['kilos'], 'sent' => $caught['sent_kg'], 'lost' => $caught['lost_kg'], 'own' => $own, 'water' => $water, 'weighed_on' => $card['weighed_on'], 'stocked' => $stocked['kg'], 'in' => $moved['in']['kg'], 'out' => $moved['out']['kg'], 'growth' => $growth, 'fed' => $fed['kg']],
            'stocked' => $stocked, 'fcr' => $need === null ? round($fed['kg'] / $growth, 2) : null, 'need' => $need, 'guessed' => $alive > 0 || collect([...$moves['in'], ...$moves['out']])->contains(fn (array $m) => ! $m['typed']),
            'per_kg' => $kilos > 0 && $cost > 0 ? (int) round($cost / $kilos) : null, 'per_kg_need' => $noKg > 0 ? 'out_kg' : ($water === null ? 'water' : ($kilos > 0 ? null : 'no_fish')),
            // Fish sold by the piece, without kilos, brought money too: then nobody knows the price of a kilo.
            'price' => $priced > 0 && $caught['paisa'] > 0 && ! $records->contains(fn (object $r) => $r->kind === 'out' && $r->why === 'sold' && (float) $r->qty <= 0) ? (int) round($caught['paisa'] / $priced) : null,
            // Fish in the water have no price yet: what is left of a kilo is told when the cycle is over.
            'left_kg' => ! $running && $kilos > 0 ? (int) round($left / $kilos) : null, 'left_decimal' => ! $running && $size !== null ? (int) round($left / $size) : null, 'left_day' => ! $running ? (int) round($left / $days) : null, 'size' => $size,
            'kinds' => $this->kinds($caught),
        ];
    }

    /** What came of each kind of fish. Costs are not split. @param array<string, mixed> $caught @return list<array{name: string, kg: float, share: ?float, paisa: int}> */
    private function kinds(array $caught): array
    {
        $all = (float) $caught['kilos'];

        return collect($caught['kinds'])->map(fn (array $k) => ['name' => $k['name'] ?? (string) __('fish_profit.mixed'), 'kg' => $k['kilos'], 'share' => $all > 0 ? round($k['kilos'] * 100 / $all, 1) : null, 'paisa' => $k['paisa']])->sortByDesc('kg')->values()->all();
    }

    /**
     * What was said to be for a cycle and stands on the pond in the books.
     *
     * @param  Collection<string, LivestockBatch>  $batches
     * @return array<string, list<array{day: string, name: string, paisa: int}>>
     */
    private function linked(Collection $batches): array
    {
        $out = [];

        foreach (BeforeFish::ofAll($this->business, $batches) as $id => $of) {
            $lines = [
                ...$of['records']->filter(fn (LivestockRecord $r) => (int) $r->cost_paisa > 0)->map(fn (LivestockRecord $r) => ['day' => $r->done_on->toDateString(), 'name' => trim((string) (data_get($r->details, 'name') ?: __('fish_daily.care.whats.'.Care::what($r)))), 'paisa' => (int) $r->cost_paisa])->values()->all(),
                ...$of['costs']->map(fn (object $c) => ['day' => $c->day, 'name' => PondCosts::said($c->kind, $c->words), 'paisa' => (int) $c->paisa])->values()->all(),
            ];
            $lines === [] || $out[(string) $id] = collect($lines)->sortBy('day')->values()->all();
        }

        return $out;
    }

    /**
     * The lease for the days of each cycle; a day belongs to one cycle only, and days without fish are kept apart.
     *
     * @param  Collection<string, LivestockBatch>  $batches
     * @return array<string, array{paisa: int, days: int, empty_paisa: int, empty_days: int, from: string}>
     */
    private function leases(Collection $batches): array
    {
        $rows = $this->leaseRows = FishLeasePond::query()->withoutGlobalScope('business')->where('business_id', $this->business->getKey())->with('lease')->get()->groupBy(fn (FishLeasePond $p) => (string) $p->livestock_unit_id);
        $out = [];
        $next = fn (string $day) => CarbonImmutable::parse($day)->addDay()->toDateString();

        foreach ($batches->groupBy(fn (LivestockBatch $b) => (string) $b->livestock_unit_id) as $unitId => $here) {
            if (! isset($rows[$unitId])) {
                continue;
            }

            $of = fn (string $from, string $to) => $from > $to ? ['paisa' => 0, 'days' => 0] : LeaseCost::perDay($here->first()->unit, $from, $to, $rows[$unitId]);
            $free = null;
            $empty = ['paisa' => 0, 'days' => 0];

            foreach ($here->sortBy(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString().$b->created_at) as $b) {
                $start = $b->operation->starts_on->toDateString();
                $end = $b->isRunning() ? $this->today : ($b->operation->ends_on?->toDateString() ?? $this->today);
                $gap = $free === null ? ['paisa' => 0, 'days' => 0] : $of($free, CarbonImmutable::parse($start)->subDay()->toDateString());
                $from = max($start, $free ?? $start);
                $mine = $of($from, $end);
                $empty = ['paisa' => $empty['paisa'] + $gap['paisa'], 'days' => $empty['days'] + $gap['days']];
                $free = max($free ?? '', $next($end));

                if ($mine['days'] > 0 || $gap['days'] > 0) {
                    $out[(string) $b->getKey()] = ['paisa' => $mine['paisa'], 'days' => $mine['days'], 'empty_paisa' => $gap['paisa'], 'empty_days' => $gap['days'], 'from' => $from];
                }
            }

            $rest = $of($free, $this->today);
            $empty = ['paisa' => $empty['paisa'] + $rest['paisa'], 'days' => $empty['days'] + $rest['days']];
            $empty['days'] < 1 || $this->empty[] = ['pond' => (string) $here->first()->unit->asset->name] + $empty;
        }

        return $out;
    }

    /**
     * Fish moved between ponds with their part of the cost, one move after the other, so that fish moved twice take the cost of both ponds along.
     *
     * @param  Collection<string, LivestockBatch>  $batches
     * @param  Collection<string, Collection<int, object>>  $records
     * @param  array<string, array<string, mixed>>  $extras
     * @return array<string, array{in: list<array<string, mixed>>, out: list<array<string, mixed>>}>
     */
    private function moves(Collection $batches, Collection $records, array $extras): array
    {
        $out = [];
        $moves = FishMove::query()->withoutGlobalScope('business')->where('business_id', $this->business->getKey())->standing()->with('rows')->orderBy('done_on')->orderBy('created_at')->orderBy('id')->get()
            ->filter(fn (FishMove $m) => isset($batches[(string) $m->from_batch_id], $batches[(string) $m->to_batch_id]))->values();

        foreach ($moves as $i => $m) {
            [$from, $to, $day] = [(string) $m->from_batch_id, (string) $m->to_batch_id, $m->done_on->toDateString()];
            $rows = $records[$from] ?? collect();
            $kilos = Weights::moved($batches[$from], $m, $rows);
            $later = $moves->slice($i + 1)->filter(fn (FishMove $x) => (string) $x->from_batch_id === $from && $x->done_on->toDateString() === $day)->values()->all();
            [$part, $whole, $by] = Weights::share($batches[$from], $m, $rows, $later, $kilos);
            $cost = max(0, $this->until($batches[$from], $day, $extras[$from]['lease'] ?? null));
            $paisa = $whole < 1 ? 0 : Num::mulDiv($cost, min($part, $whole), $whole);
            $row = ['day' => $day, 'heads' => (int) $m->rows->sum('heads'), 'kg' => $kilos['kg'], 'typed' => $kilos['typed'], 'by' => $by, 'part' => $part, 'whole' => $whole, 'cost' => $cost, 'paisa' => $paisa];
            $out[$from] ??= ['in' => [], 'out' => []];
            $out[$to] ??= ['in' => [], 'out' => []];
            $out[$from]['out'][] = ['other' => $to, 'name' => Cycles::name($batches[$to])] + $row;
            $out[$to]['in'][] = ['other' => $from, 'name' => Cycles::name($batches[$from])] + $row;
            $this->dated[$from][] = ['day' => $day, 'paisa' => -$paisa];
            $this->dated[$to][] = ['day' => $day, 'paisa' => $paisa];
        }

        return $out;
    }

    /** All that counts in the cost of a cycle until the end of a day. @param array<string, mixed>|null $lease */
    private function until(LivestockBatch $b, string $day, ?array $lease): int
    {
        $sum = array_sum(array_column(array_filter($this->dated[(string) $b->getKey()], fn (array $d) => $d['day'] <= $day), 'paisa'));

        return $sum + (($lease['on'] ?? false) && $lease['from'] <= $day ? LeaseCost::perDay($b->unit, $lease['from'], $day, $this->leaseRows[(string) $b->livestock_unit_id])['paisa'] : 0);
    }

    /**
     * @param  Collection<int, object>  $papers
     * @param  Collection<string, LivestockBatch>  $batches
     * @param  array<string, list<array{day: string, name: string, paisa: int}>>  $linked
     */
    private function books(Collection $papers, Collection $batches, array $linked): void
    {
        $this->books = array_fill_keys(['cycles', 'linked', 'ponds', 'hatchery', 'apart'], ['cost' => 0, 'income' => 0]);
        $loose = [];

        foreach ($papers as $p) {
            $at = match (true) {
                str_starts_with($p->place, 'b-') && isset($batches[substr($p->place, 2)]) => 'cycles', str_starts_with($p->place, 'u-') => 'ponds', str_starts_with($p->place, 'h-') => 'hatchery', default => 'apart'
            };
            $this->books[$at][$p->income ? 'income' : 'cost'] += $p->paisa;

            if ($at === 'ponds' || $at === 'apart') {
                $loose[$at.'|'.$p->heading] ??= ['place' => $at, 'name' => $p->heading, 'cost' => 0, 'income' => 0];
                $loose[$at.'|'.$p->heading][$p->income ? 'income' : 'cost'] += $p->paisa;
            }
        }

        // The books have it on the pond; here it stands with the cycles, and so not with the ponds.
        $this->books['linked']['cost'] = (int) collect($linked)->flatten(1)->sum('paisa');
        $this->books['ponds']['cost'] -= $this->books['linked']['cost'];
        $this->loose = collect($loose)->filter(fn (array $r) => $r['cost'] !== 0 || $r['income'] !== 0)->sortBy([['place', 'desc'], ['cost', 'desc']])->values()->all();
    }
}
