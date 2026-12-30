<?php

namespace App\Modules\GarageJobs\Support;

use App\Models\Business;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageBills\Support\GarageItems;
use App\Modules\GarageJobs\Models\GarageJob as J;
use App\Modules\GarageJobs\Models\GarageJobLine as L;
use App\Modules\GarageJobs\Models\GarageWork;
use App\Modules\GarageWarranties\Support\Comebacks;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Stock\Support\Num;
use App\Modules\Vat\Support\VatBook;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M84.02 The work and the parts of a job card, and the only writer of
 * garage_job_lines. The sum of the lines that stand is the estimate.
 *
 *  - A part of the own stock stays in the stock until the bill; until then it
 *    shows as "on a job" (held()). An estimate may name more than is there.
 *  - A line written after the customer's yes is marked "added".
 *  - Lines change while the job is open and has no bill; "done" too.
 *  - A dropped line stays in the table, for the history.
 *
 * Added by hand (batch 47).
 */
final class Lines
{
    // -------------------------------------------------------------- reading

    /** The lines that stand, in their order. @return Collection<int, L> with item.baseUnit */
    public static function of(J $job, bool $dropped = false): Collection
    {
        return L::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->when(! $dropped, fn ($q) => $q->where('state', L::STANDS))->with('item.baseUnit')->orderBy('position')->orderBy('id')->get();
    }

    /** The same for many jobs in one query. @param iterable<J|string> $jobs @return array<string, Collection<int, L>> job id => lines */
    public static function ofMany(iterable $jobs): array
    {
        $ids = collect($jobs)->map(fn ($j) => $j instanceof J ? (string) $j->getKey() : (string) $j)->values()->all();
        $rows = $ids === [] ? collect() : L::query()->withoutGlobalScope('business')->whereIn('job_id', $ids)->where('state', L::STANDS)->with('item.baseUnit')->orderBy('position')->orderBy('id')->get()->groupBy('job_id');

        return collect($ids)->mapWithKeys(fn (string $id) => [$id => $rows->get($id, collect())])->all();
    }

    /** What the lines come to, and how many have no price yet. @param iterable<L> $lines @param list<string> $free ids of lines somebody took under warranty (Comebacks::freeIds()): they cost nothing @return array{sum: int, labour: int, parts: int, open: int} */
    public static function sums(iterable $lines, array $free = []): array
    {
        $out = ['sum' => 0, 'labour' => 0, 'parts' => 0, 'open' => 0];

        foreach ($lines as $line) {
            $total = in_array((string) $line->getKey(), $free, true) ? 0 : $line->total();
            $total === null && $out['open']++;
            $out['sum'] += (int) $total;
            $out[$line->kind === L::LABOUR ? 'labour' : 'parts'] += (int) $total;
        }

        return $out;
    }

    /** What the lines of the card come to, without VAT that is added on top. */
    public static function estimate(J $job): int
    {
        return self::sums(self::of($job), Comebacks::freeIds($job))['sum'];
    }

    /**
     * What the customer would pay by the card as it is now: sums(), the VAT of the bill, and all of it (batch 51).
     *
     * @param  iterable<L>|null  $lines
     * @param  list<string>|null  $free
     * @return array{sum: int, labour: int, parts: int, open: int, vat: int, added: int, pays: int} vat: all of it; added: what of it comes on top of the prices
     */
    public static function pays(J $job, ?Business $business = null, ?iterable $lines = null, ?array $free = null): array
    {
        $business ??= Business::query()->findOrFail($job->business_id);
        $lines ??= self::of($job);
        $free ??= Comebacks::freeIds($job);
        $sums = self::sums($lines, $free);
        [$vat, $added] = array_values(self::vat($business, [$lines], $free)[0]);

        return $sums + ['vat' => $vat, 'added' => $added, 'pays' => $sums['sum'] + $added];
    }

    /**
     * The VAT the bill will have on these lines, line by line as VatLines::apply() does it; the rates of all jobs are read once.
     *
     * @param  array<array-key, iterable<L>>  $groups  lines by job
     * @param  list<string>  $free
     * @return array<array-key, array{vat: int, added: int}>
     */
    public static function vat(Business $business, array $groups, array $free = []): array
    {
        if (! VatBook::enabled($business)) {
            return array_map(fn () => ['vat' => 0, 'added' => 0], $groups);
        }

        $own = GarageItems::ids($business);
        // Work and parts from outside are sold as two products of the garage; before the first bill these are not there yet and have the usual rate.
        $item = fn (L $l) => $l->kind === L::PART && $l->item_id !== null ? (string) $l->item_id : ($own[$l->kind === L::LABOUR ? 'labour' : 'outside'] ?? (string) Str::uuid());
        $inside = VatBook::inclusive($business);
        $rows = [];

        foreach ($groups as $key => $lines) {
            foreach ($lines as $line) {
                $total = in_array((string) $line->getKey(), $free, true) ? 0 : (int) $line->total();
                $total > 0 && $rows[] = [$key, $item($line), $total];
            }
        }

        $rates = VatBook::ratesFor($business, array_column($rows, 1));
        $out = array_map(fn () => ['vat' => 0, 'added' => 0], $groups);

        foreach ($rows as [$key, $id, $total]) {
            $vat = VatBook::lineVatWith($rates[$id] ?? null, $total, $inside)['vat_paisa'];
            $out[$key]['vat'] += $vat;
            $out[$key]['added'] += $inside ? 0 : $vat;
        }

        return $out;
    }

    /** Whether the lines of this job may be changed now. */
    public static function canChange(J $job): bool
    {
        return $job->isOpen() && ! $job->refused();
    }

    // -------------------------------------------------------------- writing

    /**
     * @param  array<string, mixed>  $data  kind; name, or work_id (labour) or item_id (part); qty (text), unit, price_paisa (null = not known yet; missing for a part or usual work = its own price), problem_id
     *
     * @throws GarageJobException state, kind, line_name, part, qty, price, many_lines
     */
    public static function add(J $job, array $data, string $userId): L
    {
        return DB::transaction(function () use ($job, $data, $userId) {
            $row = self::open($job);

            if (L::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->where('state', L::STANDS)->count() >= ($most = (int) Settings::get('lines_max'))) {
                throw new GarageJobException('many_lines', ['n' => Display::number($most)], 'line');
            }

            $line = new L;
            $line->forceFill(self::facts($row, $data, null) + [
                'job_id' => $row->getKey(), 'business_id' => $row->business_id, 'position' => 1 + (int) L::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->max('position'),
                'stage' => Consents::last($row) === null ? L::ESTIMATE : L::ADDED, 'state' => L::STANDS, 'created_by' => $userId,
            ])->save();

            return $line;
        });
    }

    /** Words, number, price or problem of a line; its kind stays. Only keys that are given change. @param array<string, mixed> $data name, qty, unit, price_paisa, problem_id @throws GarageJobException state, line_gone, line_name, qty, price */
    public static function change(L $line, array $data): L
    {
        return DB::transaction(function () use ($line, $data) {
            [$job, $row] = self::locked($line);
            $row->forceFill(self::facts($job, $data + ['name' => $row->name, 'qty' => (string) $row->qty, 'unit' => $row->unit, 'price_paisa' => $row->price_paisa, 'problem_id' => $row->problem_id], $row))->save();

            return $line->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** Not wanted or not needed after all. Pass $undo to take it back in. @throws GarageJobException state, line_gone */
    public static function drop(L $line, bool $undo = false): L
    {
        return DB::transaction(function () use ($line, $undo) {
            [, $row] = self::locked($line, $undo);
            $row->forceFill(['state' => $undo ? L::STANDS : L::DROPPED])->save();

            return $line->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** The work of this line is done, or not yet after all. @throws GarageJobException state, line_gone */
    public static function done(L $line, bool $done, string $userId): L
    {
        return DB::transaction(function () use ($line, $done, $userId) {
            [, $row] = self::locked($line);

            if ($row->isDone() !== $done) {
                $row->forceFill(['done_at' => $done ? now() : null, 'done_by' => $done ? $userId : null])->save();
            }

            return $line->setRawAttributes($row->getAttributes(), true);
        });
    }

    // ---------------------------------------------------- parts of the stock

    /** Goods that can stand on a job as a part of the own stock. @return Builder<Item> */
    public static function goods(Business $business): Builder
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->with('baseUnit');
    }

    /** Parts that stand on jobs without a bill yet. @param list<string>|null $itemIds @return array<string, int> item id => thousandths of the base unit */
    public static function held(Business $business, ?array $itemIds = null, ?string $exceptJob = null): array
    {
        return DB::table('garage_job_lines as l')->join('garage_jobs as j', 'j.id', '=', 'l.job_id')->where('l.business_id', $business->getKey())->whereNotNull('l.item_id')->where('l.state', L::STANDS)->whereIn('j.state', J::OPEN)
            ->when($itemIds !== null, fn ($q) => $q->whereIn('l.item_id', $itemIds))->when($exceptJob !== null, fn ($q) => $q->where('l.job_id', '!=', $exceptJob))
            // A ready job may have its bill already: then the parts have left the stock.
            ->whereNotExists(fn ($b) => $b->from('garage_bills as b')->whereColumn('b.job_id', 'j.id')->where('b.state', GarageBill::OPEN))
            ->groupBy('l.item_id')->selectRaw('l.item_id, sum(l.qty) as qty')->pluck('qty', 'item_id')->map(fn ($q) => Num::parse((string) $q, Num::QTY))->all();
    }

    /** What lies in the store a bill takes from. @param list<string> $itemIds @return array<string, int> item id => thousandths */
    public static function inStock(Business $business, array $itemIds): array
    {
        $here = $itemIds === [] ? collect() : DB::table('stock_balances')->where('stock_location_id', SalesForms::defaultStore($business))->whereIn('item_id', $itemIds)->pluck('qty_base', 'item_id');

        return collect($itemIds)->mapWithKeys(fn (string $id) => [$id => Num::parse((string) ($here[$id] ?? '0'), Num::QTY)])->all();
    }

    /** For the list of the form: "name · how many are there", with the price for who may see it. @return array<string, string> */
    public static function options(Business $business, bool $price): array
    {
        $items = self::goods($business)->orderBy('name')->limit(500)->get();
        $ids = array_map(strval(...), $items->modelKeys());
        $here = self::inStock($business, $ids);
        $held = self::held($business, $ids);

        return $items->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => $i->name.' · '.__('garage_jobs.lines.here', ['qty' => Display::quantity(Num::format(max(0, $here[(string) $i->getKey()] - ($held[(string) $i->getKey()] ?? 0)), 3)).' '.$i->unitSymbol()]).($price && $i->sell_price !== null ? ' · '.Display::money($i->sell_price) : '')])->all();
    }

    // --------------------------------------------------------------- inside

    /** @throws GarageJobException state, billed */
    private static function open(J $job): J
    {
        $row = Jobs::lock($job);
        Jobs::assertOpen($row);

        if ($row->refused()) {
            throw new GarageJobException('refused');
        }

        Jobs::unbilled($row);

        return $row;
    }

    /** @return array{0: J, 1: L} both as they are now @throws GarageJobException */
    private static function locked(L $line, bool $dropped = false): array
    {
        $job = self::open(J::query()->withoutGlobalScope('business')->findOrFail($line->job_id));
        $row = L::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($line->getKey());

        if ($row->stands() === $dropped) {
            throw new GarageJobException('line_gone', [], 'line');
        }

        return [$job, $row];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> columns @throws GarageJobException */
    private static function facts(J $job, array $data, ?L $now): array
    {
        $kind = $now?->kind ?? (in_array($data['kind'] ?? null, L::KINDS, true) ? (string) $data['kind'] : throw new GarageJobException('kind', [], 'kind'));
        $name = Jobs::text($data['name'] ?? null, 120);
        $unit = Jobs::text($data['unit'] ?? null, 20);
        $price = isset($data['price_paisa']) ? (int) $data['price_paisa'] : null;
        $told = array_key_exists('price_paisa', $data) && $data['price_paisa'] !== null;
        $more = [];

        if ($now === null && $kind === L::PART) {
            $item = (Str::isUuid($data['item_id'] ?? null) ? self::goods(Business::query()->findOrFail($job->business_id))->find($data['item_id']) : null) ?? throw new GarageJobException('part', [], 'item_id');
            $name = mb_substr((string) $item->name, 0, 120);
            $unit = $item->unitSymbol();
            $told || $item->sell_price === null || $price = Money::toPaisa((string) $item->sell_price);
            $more = ['item_id' => $item->getKey()];
        } elseif ($now === null && $kind === L::LABOUR && Str::isUuid($data['work_id'] ?? null)) {
            $work = GarageWork::query()->withoutGlobalScope('business')->where('business_id', $job->business_id)->where('active', true)->find($data['work_id']) ?? throw new GarageJobException('work', [], 'work_id');
            $name ??= (string) $work->name;
            $told || $price = $work->price_paisa;
            $more = ['work_id' => $work->getKey()];
        }

        if ($name === null) {
            throw new GarageJobException('line_name', [], 'name');
        }

        $qty = Num::parse((string) (filled($data['qty'] ?? null) ? $data['qty'] : '1'), Num::QTY);

        if ($qty <= 0 || $qty > 99999999) {
            throw new GarageJobException('qty', [], 'qty');
        }
        if ($kind === L::OWN) {
            $price = null;
        }
        if ($price !== null && ($price < 0 || $price > 100 * (int) Settings::get('price_max_taka'))) {
            throw new GarageJobException('price', [], 'price');
        }

        $problem = $data['problem_id'] ?? null;
        $problem = Str::isUuid($problem) ? $job->problems()->whereKey($problem)->value('id') : null;

        return $more + ['kind' => $kind, 'name' => $name, 'qty' => Num::format($qty, 3), 'unit' => $kind === L::PART && $now !== null ? $now->unit : $unit, 'price_paisa' => $price, 'problem_id' => $problem];
    }
}
