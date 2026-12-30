<?php

namespace App\Modules\FishCycles\Support;

use App\Models\Business;
use App\Modules\FishCycles\Models\FishCycle;
use App\Modules\FishCycles\Models\FishMove;
use App\Modules\FishCycles\Models\FishStocking;
use App\Modules\FishCycles\Models\FishStockingRow;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockBatchKind;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Modules\LivestockBooks\Support\Trades;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.02 The cycles of a fish farm: a simple front on the batches of a pond
 * (M30.02, operation fish_cycle), and the only writer of fish_cycles,
 * fish_stockings and fish_stocking_rows.
 *
 *     Cycles::running($business);              // Collection of LivestockBatch with unit.asset, unit.fish, operation, kinds, cycle
 *     Cycles::find($business, $batchId);       // or 404
 *     Cycles::name($batch);                    // "উত্তর পুকুর: রুই, কাতলা, ডিসেম্বর ২০২৬"
 *     Cycles::alive($batch);                   // [kind id => about so many]; '' = written without a kind (deaths, mostly below zero)
 *     Cycles::lastWeight($batch, $kindId);     // ['kg' => 0.42, 'day' => '2026-12-20'] of one fish on average, or null
 *     Cycles::inWater($batch);                 // about so many kilos, or null while nothing was weighed
 *
 *  - start() does in one step what M30 does in three: the cycle, the fish by
 *    species, and what they cost ("counted": they are in the number already).
 *  - Fish of the own hatchery (M85.05) come through Hatchery\Support\FromHatchery:
 *    no money moves, and the round and the cycle know of each other.
 *  - Lock order: the business, then the unit, then the rest.
 *
 * Added by hand (batch 47).
 */
final class Cycles
{
    /** Marks rows of livestock_records that only the pages of a fish farm take back. */
    public const OWNER = 'fish_cycles';

    /** How they came, as Heads::put() says it. */
    private const WHY = [FishStocking::BOUGHT => 'bought', FishStocking::OWN => 'born', FishStocking::FREE => 'had', FishStocking::HAD => 'had'];

    /** The class of the hatchery (M85.05) that gives fry to a pond. */
    private const HATCHERY = 'App\\Modules\\Hatchery\\Support\\FromHatchery';

    /** Cycles that run, by name of the pond. @return Collection<int, LivestockBatch> */
    public static function running(Business $business): Collection
    {
        return self::query($business)->running()->get()->sortBy(fn (LivestockBatch $b) => $b->unit->asset->name, SORT_NATURAL)->values();
    }

    /** All cycles but those opened by mistake, the newest first. @return Collection<int, LivestockBatch> */
    public static function all(Business $business): Collection
    {
        return self::query($business)->whereHas('operation', fn ($q) => $q->withoutGlobalScope('business')->where('status', '!=', 'cancelled'))->get()->sortByDesc(fn (LivestockBatch $b) => $b->operation->starts_on->toDateString().$b->created_at.$b->getKey())->values();
    }

    /** One cycle of this business, or 404. */
    public static function find(Business $business, string $batchId): LivestockBatch
    {
        Str::isUuid($batchId) || abort(404);

        return self::query($business)->whereKey($batchId)->first() ?? abort(404);
    }

    /** The cycle that runs in a pond, or null. */
    public static function in(LivestockUnit $pond): ?LivestockBatch
    {
        return LivestockBatch::query()->withoutGlobalScope('business')->where('running_pond_id', $pond->getKey())->with(['unit.asset', 'unit.fish', 'operation', 'kinds', 'cycle'])->first();
    }

    /** "উত্তর পুকুর: রুই, কাতলা, ডিসেম্বর ২০২৬". */
    public static function name(LivestockBatch $batch): string
    {
        return $batch->unit->asset->name.': '.$batch->operation->title;
    }

    /** Day of the cycle: 1 on the day the fish were put in. */
    public static function day(LivestockBatch $batch, ?string $on = null): int
    {
        $on ??= $batch->isRunning() ? CycleSettings::today() : ($batch->operation->ends_on?->toDateString() ?? CycleSettings::today());

        return max(1, (int) CarbonImmutable::parse($batch->operation->starts_on->toDateString())->diffInDays(CarbonImmutable::parse($on)) + 1);
    }

    /** About so many alive, by id of the kind; "" for what was written without one. @return array<string, int> */
    public static function alive(LivestockBatch $batch): array
    {
        return Heads::of($batch)->kinds;
    }

    /**
     * The average weight of one fish at the last weighing: of a kind, or
     * without one of the whole pond (weighed together). A cycle with one kind
     * needs no kind said.
     *
     * @return array{kg: float, day: string}|null
     */
    public static function lastWeight(LivestockBatch $batch, ?string $kindId = null): ?array
    {
        return self::lastWeights([(string) $batch->getKey()])[(string) $batch->getKey()][$batch->kinds->count() === 1 ? 'any' : (string) $kindId] ?? null;
    }

    /**
     * The last weights of many cycles in one query: by id of the kind, "" for
     * those weighed together, "any" for the last one whatever it was.
     *
     * @param  list<string>  $batchIds
     * @return array<string, array<string, array{kg: float, day: string}>>
     */
    public static function lastWeights(array $batchIds): array
    {
        $out = [];
        // Several weighings of one day count by how many were weighed.
        $rows = $batchIds === [] ? collect() : DB::table('livestock_records')->whereIn('livestock_batch_id', $batchIds)->whereNull('cancelled_at')->where('kind', 'weight')->where('qty', '>', 0)->groupBy('livestock_batch_id', 'livestock_batch_kind_id', 'done_on')->orderBy('done_on')
            ->selectRaw("livestock_batch_id as id, livestock_batch_kind_id as kind_id, done_on, sum(qty * coalesce((details->>'sample')::numeric, 1)) / sum(coalesce((details->>'sample')::numeric, 1)) as kg")->get();

        foreach ($rows as $r) {
            $out[(string) $r->id][(string) $r->kind_id] = $out[(string) $r->id]['any'] = ['kg' => (float) $r->kg, 'day' => substr((string) $r->done_on, 0, 10)];
        }

        return $out;
    }

    /**
     * About so many kilos in the water: alive × the last average weight of
     * each kind (or of all weighed together). Null while nothing was weighed
     * or nothing is alive; a kind that was never weighed is not in it.
     */
    public static function inWater(LivestockBatch $batch): ?float
    {
        $id = (string) $batch->getKey();
        $kg = array_filter(self::water($batch, self::alive($batch), self::lastWeights([$id])[$id] ?? []), fn (?float $v) => $v !== null);

        return $kg === [] ? null : round(array_sum($kg), 1);
    }

    /**
     * Kilos in the water by kind. What died without a kind said is taken off all of them alike.
     *
     * @param  array<string, int>  $alive
     * @param  array<string, array{kg: float, day: string}>  $weights  one entry of lastWeights()
     * @return array<string, float|null>
     */
    public static function water(LivestockBatch $batch, array $alive, array $weights): array
    {
        $kinds = array_filter($alive, fn (int $n, string|int $k) => $n > 0 && $k !== '', ARRAY_FILTER_USE_BOTH) ?: (($alive[''] ?? 0) > 0 ? ['' => $alive['']] : []);
        $all = array_sum($kinds);
        $part = $all > 0 ? max(0, array_sum($alive)) / $all : 0;
        $one = $batch->kinds->count() <= 1;
        $out = [];

        foreach ($kinds as $kindId => $n) {
            $w = $one ? ($weights['any'] ?? null) : ($weights[(string) $kindId] ?? $weights[''] ?? null);
            $out[(string) $kindId] = $w === null ? null : $n * $part * $w['kg'];
        }

        return $out;
    }

    /**
     * A new cycle, or one whose fish were in the pond already when he begins.
     *
     * $data: form_key, unit_id (a pond) or pond (name of a new one, with
     * size and size_unit), starts_on, title, target_g, planned_end_on, note,
     * before_paisa (of one that was there), and those of stock(). Sent twice
     * it is one cycle.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws CycleException and those of FishPonds, Livestock, LivestockBooks and Vouchers
     */
    public static function start(Business $business, array $data, ?string $userId): LivestockBatch
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            DB::table('businesses')->where('id', $business->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $again = LivestockBatch::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return self::find($business, (string) $again->getKey());
            }

            $rows = self::rows(self::named($business, $data));
            $source = self::source($data);
            $title = trim((string) ($data['title'] ?? '')) ?: self::title(array_column($rows, 'name'), (string) $data['starts_on']);
            $batch = self::open($business, self::pond($business, $data, $userId), ['form_key' => $data['form_key'], 'title' => $title, 'starts_on' => $data['starts_on'], 'source' => $source], $userId);
            $there = ($data['origin'] ?? null) === FishStocking::HAD;
            $batch->cycle->forceFill(self::own($data) + ['was_there' => $there, 'before_paisa' => $there ? (((int) ($data['before_paisa'] ?? 0)) ?: null) : null])->save();
            self::put($business, $batch, ['done_on' => $data['starts_on']] + $data, $rows, $userId);

            return self::find($business, (string) $batch->getKey());
        });
    }

    /**
     * Fish put into a cycle that runs.
     *
     * $data: form_key, done_on, origin (bought|own|free|had), source, rows,
     * note, and of bought ones: amount_paisa (all together, when no row has
     * its own), pay (now|part|due), paid_paisa, payment_account_id, party_id
     * or party_name, transport_paisa.
     * A row: name, heads, or kg with per_kg (pieces in a kilo); size, dead
     * (on the way), amount_paisa, and of own ones hatch_lot_id, own_value_paisa.
     *
     * @param  array<string, mixed>  $data
     */
    public static function stock(LivestockBatch $batch, array $data, ?string $userId): FishStocking
    {
        return DB::transaction(function () use ($batch, $data, $userId) {
            Heads::lock($batch->unit);
            $again = FishStocking::query()->withoutGlobalScope('business')->where('business_id', $batch->business_id)->where('form_key', $data['form_key'])->first();

            $business = Business::query()->findOrFail($batch->business_id);

            return $again ?? self::put($business, $batch, $data, self::rows(self::named($business, $data)), $userId);
        });
    }

    /**
     * It was written wrongly: the fish, those dead on the way, the money and the fry of the own hatchery go back together.
     *
     * @throws CycleException undone, and those of Livestock, LivestockBooks and Vouchers
     */
    public static function unstock(FishStocking $stocking, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($stocking, $reason, $userId) {
            $batch = $stocking->batch()->with(['unit.asset', 'operation'])->firstOrFail();
            Heads::lock($batch->unit);
            $row = FishStocking::query()->withoutGlobalScope('business')->whereKey($stocking->getKey())->lockForUpdate()->firstOrFail();
            $row->undone_at === null || throw new CycleException('undone', [], 'reason');
            $lines = $row->rows()->get();

            foreach ($lines->whereNotNull('death_record_id') as $line) {
                $death = LivestockRecord::query()->withoutGlobalScope('business')->find($line->death_record_id);
                $death === null || $death->isCancelled() || Heads::undo($death, $reason, $userId);
            }

            $trade = $row->trade;
            $trade === null || $trade->isUndone() || Trades::undo($trade, $reason, $userId);

            foreach ($lines as $line) {
                $line->livestock_record_id === null || Heads::giveBack((string) $line->livestock_record_id, $reason, $userId);
                $line->hatch_move_id === null || ! class_exists(self::HATCHERY) || self::HATCHERY::back(Business::query()->findOrFail($row->business_id), (string) $line->hatch_move_id, $reason, $userId);
            }

            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 200)])->save();
            Audit::record('agri.livestock.unit.fish_stocking_undone', $row, summary: self::said('unstocked', $batch), meta: ['reason' => $reason, 'heads' => (int) $lines->sum('heads')], business: (string) $row->business_id);
        });
    }

    /** Name and plan; fish, days and money have their own steps. @param array<string, mixed> $data title, source, target_g, planned_end_on, note, before_paisa */
    public static function update(LivestockBatch $batch, array $data, ?string $userId): void
    {
        DB::transaction(function () use ($batch, $data, $userId) {
            Heads::lock($batch->unit);
            Batches::update($batch, ['title' => $data['title'], 'source' => $data['source'] ?? null, 'breed' => $batch->breed, 'age_days' => $batch->age_days]);
            $row = self::row($batch, $userId);
            $before = array_key_exists('before_paisa', $data) && $row->was_there ? ['before_paisa' => ((int) $data['before_paisa']) ?: null] : [];
            $row->forceFill(self::own($data) + $before)->save();
            $changes = Audit::diff($row);
            $changes === [] || Audit::record('agri.livestock.unit.fish_cycle_updated', $row, summary: self::said('updated', $batch), changes: $changes, business: (string) $batch->business_id);
        });
    }

    /**
     * The cycle is over. What is still in the book is said to have died or
     * is written off with a reason ("পুকুর শুকিয়ে শেষ মাছ ধরা"); fish that
     * were sold are written as a sale before.
     *
     * @param  array{dead?: int, left_reason?: ?string}  $left
     *
     * @throws CycleException left_more, and those of Livestock
     */
    public static function finish(LivestockBatch $batch, string $on, array $left, ?string $userId): void
    {
        DB::transaction(function () use ($batch, $on, $left, $userId) {
            Heads::lock($batch->unit);
            Heads::checkDay($batch->unit, $batch, $on);
            $dead = (int) ($left['dead'] ?? 0);
            $alive = Heads::of($batch)->alive;
            $dead <= $alive || throw new CycleException('left_more', ['n' => Display::quantity($alive)], 'dead');
            $dead < 1 || Records::write($batch->unit, $batch, 'death', ['form_key' => (string) Str::uuid(), 'done_on' => $on, 'heads' => $dead], $userId);
            Batches::finish($batch, $on, trim((string) ($left['left_reason'] ?? '')) ?: null, $userId);
        });
    }

    /**
     * Opened by mistake: every stocking goes back and the cycle counts
     * nowhere. Only while nothing else (feed, a death, a sale, a move) stands on it.
     *
     * @throws CycleException not_empty, and those of Livestock, LivestockBooks and Vouchers
     */
    public static function cancel(LivestockBatch $batch, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($batch, $reason, $userId) {
            Heads::lock($batch->unit);
            FishMove::query()->withoutGlobalScope('business')->standing()->where(fn ($q) => $q->where('from_batch_id', $batch->getKey())->orWhere('to_batch_id', $batch->getKey()))->exists() && throw new CycleException('not_empty', [], 'reason');
            $stockings = FishStocking::query()->withoutGlobalScope('business')->standing()->where('livestock_batch_id', $batch->getKey())->with('rows')->get();
            $mine = $stockings->flatMap(fn (FishStocking $s) => $s->rows)->flatMap(fn (FishStockingRow $r) => [$r->livestock_record_id, $r->death_record_id])->filter()->all();
            LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_batch_id', $batch->getKey())->whereNotIn('id', $mine)->exists() && throw new CycleException('not_empty', [], 'reason');
            // Money written for it (carriage, a guard) would stay behind without a cycle.
            $stockings->each(fn (FishStocking $s) => self::unstock($s, $reason, $userId));
            DB::table('vouchers')->where('operation_id', $batch->operation_id)->where('status', 'posted')->exists() && throw new CycleException('not_empty', [], 'reason');
            self::drop($batch, $reason, $userId);
        });
    }

    /** "রুই, কাতলা, ডিসেম্বর ২০২৬": the name when he gives none, in Bangla. @param list<string> $names */
    public static function title(array $names, string $day): string
    {
        $month = strtr(CarbonImmutable::parse($day)->locale('bn')->isoFormat('MMMM YYYY'), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
        $names = array_values(array_filter($names));

        return mb_substr(implode(', ', array_slice($names, 0, 3)).(count($names) > 3 ? ' '.__('fish_cycles.and_more', [], 'bn') : ''), 0, 70).', '.$month;
    }

    /** How many times fish of this cycle were paid for on the page of money, after they were stocked without a price: nobody is asked for that price again. */
    public static function pricedLater(LivestockBatch $batch): int
    {
        return LivestockTrade::query()->withoutGlobalScope('business')->where('livestock_batch_id', $batch->getKey())->where('kind', LivestockTrade::BUY)->whereNull('undone_at')->whereDoesntHave('lines', fn ($q) => $q->withoutGlobalScope('business')->whereNotNull('livestock_record_id'))->whereNotIn('id', FishStocking::query()->withoutGlobalScope('business')->where('livestock_batch_id', $batch->getKey())->whereNotNull('livestock_trade_id')->select('livestock_trade_id'))->count();
    }

    /** Fry the own hatchery could give now (FromHatchery::options): id of the lot => label, species, size, left, per_kg. @return array<string, array<string, mixed>> */
    public static function lots(Business $business): array
    {
        return class_exists(self::HATCHERY) ? self::HATCHERY::options($business) : [];
    }

    // ------------------------------------------------------------------ for Moves

    /** A cycle without fish yet, with its row of fish_cycles. @internal @param array<string, mixed> $data form_key, title, starts_on, source */
    public static function open(Business $business, LivestockUnit $pond, array $data, ?string $userId): LivestockBatch
    {
        $batch = Batches::open($pond, $data + ['why' => 'had', 'rows' => []], $userId);
        $batch->setRelation('cycle', self::row($batch, $userId));

        return $batch;
    }

    /** Take a cycle away that nothing stands on. @internal */
    public static function drop(LivestockBatch $batch, string $reason, ?string $userId): void
    {
        Batches::cancel($batch, $reason, $userId);
        // Lime and costs that were said to be for it stand on the pond again, for the next one.
        \App\Modules\FishDaily\Support\BeforeFish::part($batch);
        self::row($batch, $userId)->forceFill(['cancelled_at' => now()])->save();
    }

    // ------------------------------------------------------------------ steps

    /** The row of fish_cycles; a cycle begun on the pages of M30 gets one when it is needed. */
    private static function row(LivestockBatch $batch, ?string $userId): FishCycle
    {
        $row = FishCycle::query()->withoutGlobalScope('business')->where('livestock_batch_id', $batch->getKey())->first();

        if ($row === null) {
            $row = new FishCycle;
            $row->forceFill(['business_id' => $batch->business_id, 'livestock_batch_id' => $batch->getKey(), 'created_by' => $userId])->save();
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $rows
     *
     * @throws CycleException price_first, not_bought, lot
     */
    private static function put(Business $business, LivestockBatch $batch, array $data, array $rows, ?string $userId): FishStocking
    {
        $origin = in_array($data['origin'] ?? null, FishStocking::ORIGINS, true) ? (string) $data['origin'] : FishStocking::BOUGHT;
        $day = (string) $data['done_on'];
        $rows = self::priced($rows, $origin === FishStocking::BOUGHT ? (int) ($data['amount_paisa'] ?? 0) : 0, $origin === FishStocking::BOUGHT);

        if ($origin === FishStocking::BOUGHT && array_sum(array_column($rows, 'amount_paisa')) < 1 && (int) ($data['transport_paisa'] ?? 0) + (int) ($data['paid_paisa'] ?? 0) > 0) {
            // The carriage goes into the books with the price; without one it would be lost without a word.
            throw new CycleException('price_first', [], 'amount');
        }

        $stocking = new FishStocking;
        $stocking->forceFill(['business_id' => $business->getKey(), 'livestock_batch_id' => $batch->getKey(), 'form_key' => $data['form_key'], 'done_on' => $day, 'origin' => $origin, 'source' => self::source($data), 'note' => mb_substr(trim((string) ($data['note'] ?? '')), 0, 200) ?: null, 'created_by' => $userId])->save();
        $lines = [];

        foreach ($rows as $i => $r) {
            $move = null;

            if ($origin === FishStocking::OWN && filled($r['hatch_lot_id'] ?? null)) {
                class_exists(self::HATCHERY) || throw new CycleException('lot', [], 'rows.'.$i.'.hatch_lot_id');
                $move = (string) self::HATCHERY::take($business, (string) $r['hatch_lot_id'], (int) $r['heads'], $batch, $day, $userId, $r['own_value_paisa'] ?: null)->getKey();
            }

            $record = Heads::put($batch, (int) $r['heads'], self::WHY[$origin], $day, $userId, ['kind_name' => $r['name'], 'kg' => $r['kg'], 'note' => $r['size'], 'owner' => self::OWNER]);
            $kindId = (string) LivestockRecord::query()->withoutGlobalScope('business')->whereKey($record)->value('livestock_batch_kind_id');
            $dead = $r['dead'] < 1 ? null : Records::write($batch->unit, $batch, 'death', ['form_key' => (string) Str::uuid(), 'done_on' => $day, 'heads' => $r['dead'], 'kind_id' => $kindId, 'cause' => (string) __('fish_cycles.dead_way', [], 'bn')], $userId);
            (new FishStockingRow)->forceFill(['business_id' => $business->getKey(), 'fish_stocking_id' => $stocking->getKey(), 'line_no' => $i + 1, 'name' => $r['name'], 'livestock_batch_kind_id' => $kindId, 'heads' => $r['heads'], 'kg' => $r['kg'], 'per_kg' => $r['per_kg'], 'size' => $r['size'], 'dead' => $r['dead'] ?: null,
                'amount_paisa' => $r['amount_paisa'] ?: null, 'own_value_paisa' => $origin === FishStocking::OWN ? ($r['own_value_paisa'] ?: null) : null, 'livestock_record_id' => $record, 'death_record_id' => $dead?->getKey(), 'hatch_lot_id' => $move === null ? null : $r['hatch_lot_id'], 'hatch_move_id' => $move])->save();
            $r['amount_paisa'] < 1 || $lines[] = ['kind_id' => $kindId, 'kind_name' => $r['name'], 'heads' => $r['heads'], 'qty' => $r['kg'], 'amount_paisa' => $r['amount_paisa']];
        }

        if ($lines !== []) {
            $trade = Trades::write($business, $batch, array_intersect_key($data, array_flip(['party_id', 'party_name', 'pay', 'paid_paisa', 'payment_account_id', 'transport_paisa'])) + [
                'form_key' => $data['form_key'], 'kind' => LivestockTrade::BUY, 'what' => LivestockTradeLine::HEADS, 'done_on' => $day, 'counted' => true, 'lines' => $lines,
            ], $userId);
            $stocking->forceFill(['livestock_trade_id' => $trade->getKey()])->save();
        }

        Audit::record('agri.livestock.unit.fish_stocked', $stocking, summary: self::said('stocked', $batch), meta: ['day' => $day, 'origin' => $origin, 'heads' => (int) array_sum(array_column($rows, 'heads'))], business: $business);

        return $stocking;
    }

    /**
     * The rows as they are kept: pieces typed, or kilos × pieces in a kilo.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array{name: string, heads: int, kg: ?float, per_kg: ?float, size: ?string, dead: int, amount_paisa: int, own_value_paisa: int, hatch_lot_id: ?string}>
     *
     * @throws CycleException rows, name, heads, twice, dead_more
     */
    private static function rows(array $rows): array
    {
        $out = $seen = [];

        foreach (array_values($rows) as $i => $r) {
            $at = 'rows.'.$i.'.';
            $name = trim((string) ($r['name'] ?? ''));
            $heads = self::pieces($r);
            $kg = (float) ($r['kg'] ?? 0);

            if ($name === '' && $heads === 0 && $kg <= 0) {
                continue;
            }

            $name !== '' || throw new CycleException('name', [], $at.'name');
            $heads > 0 || throw new CycleException($kg > 0 ? 'per_kg' : 'heads', ['name' => $name], $at.($kg > 0 ? 'per_kg' : 'heads'));
            $key = Heads::nameKey($name);
            ! isset($seen[$key]) || throw new CycleException('twice', ['name' => $name], $at.'name');
            $seen[$key] = true;
            $dead = (int) ($r['dead'] ?? 0);
            $dead <= $heads || throw new CycleException('dead_more', ['n' => Display::quantity($heads)], $at.'dead');
            $out[] = ['name' => mb_substr($name, 0, 60), 'heads' => $heads, 'kg' => $kg > 0 ? $kg : null, 'per_kg' => (float) ($r['per_kg'] ?? 0) > 0 ? (float) $r['per_kg'] : null, 'size' => mb_substr(trim((string) ($r['size'] ?? '')), 0, 60) ?: null, 'dead' => $dead,
                'amount_paisa' => (int) ($r['amount_paisa'] ?? 0), 'own_value_paisa' => (int) ($r['own_value_paisa'] ?? 0), 'hatch_lot_id' => ($r['hatch_lot_id'] ?? null) ?: null];
        }

        return $out === [] ? throw new CycleException('rows', [], 'rows') : $out;
    }

    /** Fry chosen out of the own hatchery bring their name and size with them. @param array<string, mixed> $data @return array<int, array<string, mixed>> */
    private static function named(Business $business, array $data): array
    {
        $rows = array_filter((array) ($data['rows'] ?? []), is_array(...));

        if (($data['origin'] ?? null) !== FishStocking::OWN || array_filter(array_column($rows, 'hatch_lot_id')) === []) {
            return $rows;
        }

        $lots = self::lots($business);

        return array_map(function (array $r) use ($lots) {
            $lot = $lots[(string) ($r['hatch_lot_id'] ?? '')] ?? null;

            return $lot === null ? $r : ['name' => trim((string) ($r['name'] ?? '')) ?: $lot['species'], 'size' => trim((string) ($r['size'] ?? '')) ?: $lot['size'], 'per_kg' => filled($r['per_kg'] ?? null) ? $r['per_kg'] : $lot['per_kg']] + $r;
        }, $rows);
    }

    /** "২০ কেজি, কেজিতে ৮০টা" → 1600; a typed number wins. @param array<string, mixed> $row */
    public static function pieces(array $row): int
    {
        $heads = (int) ($row['heads'] ?? 0);

        return $heads > 0 ? $heads : (int) round((float) ($row['kg'] ?? 0) * (float) ($row['per_kg'] ?? 0));
    }

    /** One price for all is shared by pieces, exact to the paisa. @param list<array<string, mixed>> $rows @return list<array<string, mixed>> @throws CycleException sum */
    private static function priced(array $rows, int $total, bool $bought): array
    {
        $own = array_sum(array_column($rows, 'amount_paisa'));

        if (! $bought) {
            return array_map(fn (array $r) => ['amount_paisa' => 0] + $r, $rows);
        }
        if ($own > 0) {
            $total > 0 && $total !== $own && throw new CycleException('sum', ['total' => \App\Modules\Ledger\Support\Money::show($own)], 'amount');

            return $rows;
        }
        if ($total > 0) {
            foreach (Records::split($total, array_column($rows, 'heads')) as $i => $paisa) {
                $rows[$i]['amount_paisa'] = $paisa;
            }
        }

        return $rows;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> columns the form sets */
    private static function own(array $data): array
    {
        return ['target_g' => ((int) ($data['target_g'] ?? 0)) ?: null, 'planned_end_on' => ($data['planned_end_on'] ?? null) ?: null, 'note' => trim((string) ($data['note'] ?? '')) ?: null];
    }

    /** @param array<string, mixed> $data */
    private static function source(array $data): ?string
    {
        return mb_substr(trim((string) ($data['source'] ?? '')) ?: trim((string) ($data['party_name'] ?? '')), 0, 120) ?: null;
    }

    /** The chosen pond, or a new one. @param array<string, mixed> $data @throws CycleException pond */
    private static function pond(Business $business, array $data, ?string $userId): LivestockUnit
    {
        if (filled($data['unit_id'] ?? null)) {
            return Ponds::all($business)->firstWhere('id', $data['unit_id']) ?? throw new CycleException('pond', [], 'unit_id');
        }

        filled($data['pond'] ?? null) || throw new CycleException('pond', [], 'pond');

        return Ponds::create($business, ['form_key' => $data['form_key'], 'name' => $data['pond'], 'size' => $data['size'] ?? null, 'size_unit' => $data['size_unit'] ?? null], $userId);
    }

    private static function query(Business $business): Builder
    {
        return LivestockBatch::query()->withoutGlobalScope('business')->where('livestock_batches.business_id', $business->getKey())
            ->whereHas('unit', fn ($q) => $q->withoutGlobalScope('business')->where('form', LivestockUnit::POND))->with(['unit.asset', 'unit.fish', 'operation', 'kinds', 'cycle']);
    }

    private static function said(string $what, LivestockBatch $batch): string
    {
        return (string) __('fish_cycles.audit.'.$what, ['who' => $batch->label()], 'bn');
    }
}
