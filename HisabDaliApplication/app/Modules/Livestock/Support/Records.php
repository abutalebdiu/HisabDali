<?php

namespace App\Modules\Livestock\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CarePlans\Support\CareTasks;
use App\Modules\DairyBreeding\Support\Breeding;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M30.02 What happens to an animal, a batch or a pond: feed, treatment,
 * vaccine, worming, weight, death, birth, breeding, milk, eggs, work on the
 * water, a note. The only writer of livestock_records beside Heads.
 *
 *  - Feed, medicine and lime come out of the own stock (voucher
 *    livestock_use), were bought (expense on 5981 or 5982, paid or owed), or
 *    only the amount is written.
 *  - What the farmer types from the packet or the vet's paper about the days
 *    after a medicine becomes a last day for milk, meat, eggs and fish:
 *    waiting(). Nothing is proposed or worked out here.
 *  - A wrong record is cancelled with a reason; its voucher is reversed with
 *    it, and only with it (RecordKeeper).
 *  - Lock order: business, unit (Heads::lock), then stock and books.
 *
 * Added by hand (batch 25).
 */
final class Records
{
    /** What may not be sold while the days after a medicine run. */
    public const WAIT = ['milk', 'meat', 'eggs', 'fish'];

    /** Times of day eggs may be picked up at, when a sheet keeps them apart (batch 35). */
    public const EGG_TIMES = ['morning', 'evening'];

    /** How an animal was weighed (batch 36). */
    public const WEIGHED = ['scale', 'tape', 'eye'];

    /** Kinds that may cost something. */
    public const COSTS = ['feed', 'treatment', 'vaccine', 'worming', 'water', 'breeding'];

    /** What may still be written for a flock that is over, on one of its days and not out of the stock (batch 51). */
    public const LATE = ['feed', 'treatment', 'vaccine', 'worming'];

    /**
     * $data by kind:
     *  all        form_key, line_no, done_on, note, kind_id (kind of fish)
     *  with cost  name, qty, unit, source (none|stock|bought), item_id, stock_location_id, cost_paisa, pay (now|due), payment_account_id, party_id
     *  treatment, vaccine, worming   seen, dose, by_whom, wait [milk|meat|eggs|fish => days], entry_id, next_on, remind_days, answers (id of the record whose next day this is)
     *  weight     qty (kg of one), sample (how many were weighed), how (scale|tape|eye), girth, length (inches of the tape; batch 36)
     *  death      heads, cause, lost (gone, not dead)
     *  birth      heads (alive), dead_born, answers
     *  breeding   by_whom, name (bull or straw), next_on (expected day)
     *  milk       morning, evening (litres), at (morning|evening: the row is of this time only)
     *  eggs       qty (good), broken, small (how many of the good are small or odd), time (morning|evening; a sheet that keeps them apart)
     *  drink      qty (litres of water that birds drank; batch 35)
     *  water      work on a pond (lime|fertilizer|medicine|change|other), seen (why), by_whom, wait (batch 47)
     *  feed       kg (kilos, when it was counted in bags), morning (how much of it was given in the morning; batch 47)
     *  late       what was forgotten for a cycle of a pond that is over: given on one of its days, bought or only noted (batch 48)
     *  note       look (key of lang fish_daily.looks: how the water looked; batch 47)
     *
     * @param  array<string, mixed>  $data
     *
     * @throws LivestockException and those of Vouchers, Stock and Lots
     */
    public static function write(LivestockUnit $unit, ?LivestockBatch $batch, string $kind, array $data, ?string $userId): LivestockRecord
    {
        in_array($kind, LivestockRecord::WRITTEN, true) || throw new \InvalidArgumentException("No such record: {$kind}");

        return DB::transaction(function () use ($unit, $batch, $kind, $data, $userId) {
            $row = Heads::lock($unit)->load('asset');
            $line = (int) ($data['line_no'] ?? 0);
            $again = LivestockRecord::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', $data['form_key'])->where('line_no', $line)->first();

            if ($again !== null) {
                // The page of a form whose record was taken back since: nothing is written, and he is told so.
                return $again->isCancelled() ? throw new LivestockException('cancelled', [], 'done_on') : $again;
            }
            if (! in_array($kind, self::kindsFor($row, $batch), true)) {
                throw new LivestockException('kind_here', [], 'kind');
            }

            $day = (string) $data['done_on'];
            self::checkDay($row, $batch, $kind, $data);
            $details = self::details($kind, $data);

            if ($kind === 'death' || ($kind === 'birth' && ! $row->isAnimal())) {
                $heads = (int) $data['heads'];
                $record = Heads::move($batch ?? $row, $kind, $kind === 'death' ? (($data['lost'] ?? false) ? 'lost' : 'dead') : null, $kind === 'death' ? -$heads : $heads, $day, $userId, ['kind_id' => $data['kind_id'] ?? null, 'form_key' => $data['form_key'], 'line_no' => $line, 'details' => $details]);
                self::answer($record, $data['answers'] ?? null);

                return $record;
            }
            if ($row->isAnimal() && $kind !== 'note' && Heads::of($row)->alive < 1) {
                throw new LivestockException('gone', [], 'done_on');
            }

            $kindId = self::fish($batch, $data['kind_id'] ?? null);
            $nextOn = in_array($kind, Care::KINDS, true) ? (($data['next_on'] ?? null) ?: null) : null;

            if ($nextOn !== null && $nextOn <= $day) {
                throw new LivestockException('next_before', [], 'next_on');
            }

            $voucher = in_array($kind, self::COSTS, true) ? self::voucher($row, $batch, $kind, $data, $userId) : null;
            $until = array_values((array) ($details['wait'] ?? []));

            $record = new LivestockRecord;
            $record->forceFill([
                'business_id' => $row->business_id, 'livestock_unit_id' => $row->getKey(), 'livestock_batch_id' => $batch?->getKey(), 'livestock_batch_kind_id' => $kindId, 'kind' => $kind, 'done_on' => $day,
                'qty' => match ($kind) {
                    'milk' => round((float) ($data['morning'] ?? 0) + (float) ($data['evening'] ?? 0), 3),
                    'birth' => (int) $data['heads'],
                    default => filled($data['qty'] ?? null) ? $data['qty'] : null,
                },
                'unit' => match ($kind) {
                    'milk', 'drink' => 'litre',
                    'weight' => 'kg',
                    'eggs', 'birth' => 'piece',
                    default => ($data['source'] ?? null) === 'stock' ? StockPick::unitOf($data['item_id'] ?? null) : (($data['unit'] ?? null) ?: null),
                },
                'cost_paisa' => $voucher !== null ? (int) $voucher->total_paisa : (((int) ($data['cost_paisa'] ?? 0)) ?: null), 'voucher_id' => $voucher?->getKey(), 'next_on' => $nextOn, 'wait_until' => $until === [] ? null : max($until), 'details' => $details,
                'form_key' => $data['form_key'], 'line_no' => $line, 'created_by' => $userId,
            ]);

            if ($voucher !== null && $voucher->voucher_type === 'livestock_use') {
                // What it cost is what the stock says.
                $record->cost_paisa = (int) collect($voucher->getRelation('movements') ?? [])->sum(fn ($m) => abs((int) $m->total_cost_paisa));
            }

            $record->save();
            $record->setRelation('unitRow', $row)->setRelation('batch', $batch);
            self::answer($record, $data['answers'] ?? null);
            Care::plan($record);
            // Milk, eggs and feed come every day; the log keeps what changes money or what may be sold.
            ($voucher === null && $until === [] && in_array($kind, ['feed', 'drink', 'milk', 'eggs', 'weight', 'note'], true)) || Audit::record('agri.livestock.record.created', $record, summary: self::said('record', $record), meta: array_filter(['day' => $day, 'cost_paisa' => $record->cost_paisa, 'voucher' => $voucher?->number]), business: (string) $row->business_id);

            return $record;
        });
    }

    /**
     * One feeding, vaccine or worming of several animals at once (batch 35),
     * or one feeding, medicine or lime of several ponds (batch 47: the cycle
     * of each, or the pond itself where none runs):
     * a record for each, and ONE voucher with a line for each when it cost
     * something. The amount and the cost are shared by $shares (unit id =>
     * weight), alike without them; whole paisa, what is left over goes to the
     * first. $data as write(), without answers. The records carry the
     * form_key of $data and the detail "group" (how many there are); cancel()
     * of one of them takes all of them back. The same form twice gives the
     * first records again.
     *
     * @param  iterable<LivestockUnit|LivestockBatch>  $units  animals, ponds or cycles of ponds of one business
     * @param  array<string, mixed>  $data
     * @param  array<string, int>|null  $shares
     * @return Collection<int, LivestockRecord>
     *
     * @throws LivestockException and those of Vouchers, Stock and Lots
     */
    public static function writeMany(iterable $units, string $kind, array $data, ?array $shares, ?string $userId): Collection
    {
        in_array($kind, ['feed', 'treatment', 'vaccine', 'worming', 'water', 'note'], true) || throw new \InvalidArgumentException("Not for many: {$kind}");
        // Unit => its cycle, or null for an animal or a pond without fish.
        $batches = collect($units)->mapWithKeys(fn (LivestockUnit|LivestockBatch $u) => $u instanceof LivestockBatch ? [(string) $u->livestock_unit_id => $u] : [(string) $u->getKey() => null])->all();
        $ids = collect(array_keys($batches))->sort()->values();

        if ($ids->isEmpty() || $ids->count() > (int) LivestockSettings::get('group_max')) {
            throw new LivestockException($ids->isEmpty() ? 'unit' : 'group_max', ['n' => Display::number((int) LivestockSettings::get('group_max'))], 'units');
        }

        return DB::transaction(function () use ($ids, $batches, $kind, $data, $shares, $userId) {
            // Always in the same order, so that two people at once wait and do not block each other.
            $rows = $ids->map(fn (string $id) => Heads::lock(LivestockUnit::query()->withoutGlobalScope('business')->findOrFail($id))->load('asset'));
            $businessId = (string) $rows[0]->business_id;
            $again = LivestockRecord::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('form_key', $data['form_key'])->orderBy('line_no')->get();

            if ($again->isNotEmpty()) {
                return $again[0]->isCancelled() ? throw new LivestockException('cancelled', [], 'done_on') : $again;
            }

            $day = (string) $data['done_on'];
            $alive = Heads::many('livestock_unit_id', $ids->all());

            foreach ($rows as $row) {
                $batch = $batches[(string) $row->getKey()];

                if ((string) $row->business_id !== $businessId || ! ($row->isAnimal() ? $batch === null : $row->isPond()) || ! in_array($kind, self::kindsFor($row, $batch), true)) {
                    throw new LivestockException('kind_here', [], 'units');
                }
                if ($row->isAnimal() && ($alive[(string) $row->getKey()] ?? null)?->alive < 1) {
                    throw new LivestockException('gone_one', ['who' => $row->label()], 'units');
                }

                try {
                    self::checkDay($row, $batch, $kind, $data);
                } catch (LivestockException $e) {
                    throw $e->reason === 'day_before' ? new LivestockException('sheet', ['who' => $batch !== null ? $row->asset->name : $row->label(), 'why' => $e->userMessage()], 'done_on') : $e;
                }
            }

            $weights = $shares === null ? $rows->map(fn () => 1)->all() : $rows->map(fn (LivestockUnit $u) => max(0, (int) ($shares[(string) $u->getKey()] ?? 0)))->all();
            $rows = $rows->filter(fn (LivestockUnit $u, int $i) => $weights[$i] > 0)->values();
            $weights = array_values(array_filter($weights));

            if ($rows->isEmpty()) {
                throw new LivestockException('share', [], 'units');
            }

            $qty = filled($data['qty'] ?? null) ? self::split(Num::parse((string) $data['qty'], Num::QTY), $weights) : null;
            [$voucher, $costs] = in_array($kind, self::COSTS, true) ? self::groupVoucher($rows, $batches, $kind, $data, $weights, $qty, $userId) : [null, null];
            // Kilos of what was counted in bags, shared to the gram.
            $kilos = filled($data['kg'] ?? null) ? self::split((int) round((float) $data['kg'] * 1000), $weights) : null;
            $details = self::details($kind, $data) + ['group' => $rows->count()];
            $until = array_values((array) ($details['wait'] ?? []));
            $unitOf = ($data['source'] ?? null) === 'stock' ? StockPick::unitOf($data['item_id'] ?? null) : (($data['unit'] ?? null) ?: null);
            $out = collect();

            foreach ($rows as $i => $row) {
                $record = new LivestockRecord;
                $batch = $batches[(string) $row->getKey()];
                $record->forceFill([
                    'business_id' => $businessId, 'livestock_unit_id' => $row->getKey(), 'livestock_batch_id' => $batch?->getKey(), 'kind' => $kind, 'done_on' => $day, 'qty' => $qty === null ? null : Num::format($qty[$i], Num::QTY), 'unit' => $kind === 'note' ? null : $unitOf,
                    'cost_paisa' => $costs[$i] ?? null, 'voucher_id' => $voucher?->getKey(), 'wait_until' => $until === [] ? null : max($until), 'details' => ($kilos === null ? [] : ['kg' => $kilos[$i] / 1000]) + $details, 'form_key' => $data['form_key'], 'line_no' => $i, 'created_by' => $userId,
                ])->save();
                $out->push($record->setRelation('unitRow', $row)->setRelation('batch', $batch));
            }

            ($voucher === null && $until === [] && in_array($kind, ['feed', 'note'], true)) || Audit::record('agri.livestock.record.created', $out[0], summary: (string) __('livestock.audit.group'.($out[0]->unitRow->isPond() ? '_ponds' : ''), ['n' => $out->count(), 'what' => __('livestock.records.'.$kind, [], 'bn')], 'bn'), meta: array_filter(['day' => $day, 'cost_paisa' => $costs === null ? null : array_sum($costs), 'voucher' => $voucher?->number]), business: $businessId);

            return $out;
        });
    }

    /**
     * The day of a record. Batch 48 (M85.03): feed, medicine or lime that was
     * forgotten may still be written for a cycle that is over, on one of its
     * days, when it takes nothing out of the stock: the number of fish, the
     * stock and the days of the cycle stay as they are. The same for the
     * feed and the medicine of a flock (batch 51).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws LivestockException as Heads::checkDay()
     */
    private static function checkDay(LivestockUnit $unit, ?LivestockBatch $batch, string $kind, array $data): void
    {
        $day = (string) $data['done_on'];

        if (($data['late'] ?? false) && $batch !== null && in_array($kind, $unit->isPond() ? ['feed', 'treatment', 'water'] : self::LATE, true) && ($data['source'] ?? 'none') !== 'stock' && ! $batch->runsNow() && $batch->operation->status === 'completed' && $day >= $batch->operation->starts_on->toDateString() && $day <= $batch->operation->ends_on?->toDateString()) {
            return;
        }

        Heads::checkDay($unit, $batch, $day);
    }

    /** Whole numbers that add up to $total, by weight; what is left over goes to the first. @param list<int> $weights @return list<int> */
    public static function split(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        // bcmath (batch 47): the lease of a big gher shared by the money of each pond is paisa times paisa, more than 64 bits hold.
        $out = array_map(fn (int $w) => (int) bcdiv(bcmul((string) $total, (string) $w), (string) $sum, 0), array_values($weights));
        $out[0] += $total - array_sum($out);

        return $out;
    }

    /**
     * Written wrongly: stock, money, heads and reminders go back as they were.
     * A record of writeMany() goes with all of its group.
     *
     * @throws LivestockException cancelled, from_books, batch_closed, start_row, too_many, and those of Vouchers
     */
    public static function cancel(LivestockRecord $record, string $reason, ?string $userId): void
    {
        if ($record->detail('group') !== null) {
            self::cancelGroup($record, $reason, $userId);

            return;
        }

        DB::transaction(function () use ($record, $reason, $userId) {
            $unit = Heads::lock($record->unitRow);
            $row = LivestockRecord::query()->withoutGlobalScope('business')->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($row->isCancelled()) {
                throw new LivestockException('cancelled', [], 'reason');
            }
            if ($row->detail('owner') !== null) {
                throw new LivestockException('from_books', [], 'reason');
            }
            // Batch 35 (M58.03): a service or a calving goes back on the page of breeding, with the cow and the calf.
            if (in_array($row->kind, ['breeding', 'birth'], true) && Breeding::holds((string) $row->getKey())) {
                throw new LivestockException('from_breeding', [], 'reason');
            }
            if ($row->detail('finish') !== null || ($unit->isAnimal() && $row->kind === LivestockRecord::IN)) {
                throw new LivestockException('start_row', [], 'reason');
            }
            if ($row->batch !== null && $row->detail('late') === null && ! $row->batch->runsNow()) {
                throw new LivestockException('batch_closed', ['batch' => $row->batch->label()], 'reason');
            }

            $answered = LivestockRecord::query()->withoutGlobalScope('business')->where('answered_by', $row->getKey())->get();

            if (in_array($row->kind, [LivestockRecord::IN, LivestockRecord::OUT, LivestockRecord::DEATH, LivestockRecord::COUNT], true) || ($row->kind === 'birth' && $row->heads !== 0)) {
                Heads::undo($row, $reason, $userId);
            } else {
                // First the mark: RecordKeeper lets the voucher go only of a record that is cancelled.
                $row->forceFill(['cancelled_at' => now(), 'cancelled_by' => $userId, 'cancel_reason' => mb_substr($reason, 0, 200)])->save();

                if ($row->voucher !== null && $row->voucher->status === Voucher::POSTED) {
                    Vouchers::reverse($row->voucher, $reason, $userId);
                }

                Care::plan($row);
                Audit::record('agri.livestock.record.cancelled', $row, summary: self::said('record_cancelled', $row), meta: array_filter(['reason' => $reason, 'day' => $row->done_on->toDateString(), 'voucher' => $row->voucher?->number]), business: (string) $row->business_id);
            }

            foreach ($answered as $first) {
                $first->forceFill(['answered_by' => null])->save();
                Care::plan($first);
            }

            CareTasks::undone([(string) $row->getKey()]);
            $record->setRawAttributes($row->fresh()->getAttributes(), true);
        });
    }

    private static function cancelGroup(LivestockRecord $record, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($record, $reason, $userId) {
            $mine = fn () => LivestockRecord::query()->withoutGlobalScope('business')->where('business_id', $record->business_id)->where('form_key', $record->form_key);
            $mine()->orderBy('livestock_unit_id')->with('unitRow')->get()->each(fn (LivestockRecord $r) => Heads::lock($r->unitRow));
            $rows = $mine()->standing()->orderBy('line_no')->lockForUpdate()->get();

            if ($rows->isEmpty()) {
                throw new LivestockException('cancelled', [], 'reason');
            }

            // Of several ponds (batch 47): not while the cycle of one of them is over.
            foreach ($rows as $r) {
                if ($r->batch !== null && $r->detail('late') === null && ! $r->batch->runsNow()) {
                    throw new LivestockException('batch_closed', ['batch' => $r->batch->label()], 'reason');
                }
            }

            $rows->each(fn (LivestockRecord $r) => $r->forceFill(['cancelled_at' => now(), 'cancelled_by' => $userId, 'cancel_reason' => mb_substr($reason, 0, 200)])->save());
            $voucher = $rows[0]->voucher;
            $voucher?->status === Voucher::POSTED && Vouchers::reverse($voucher, $reason, $userId);
            CareTasks::undone($rows->modelKeys());
            Audit::record('agri.livestock.record.cancelled', $rows[0], summary: (string) __('livestock.audit.group_cancelled'.($rows[0]->unitRow->isPond() ? '_ponds' : ''), ['n' => $rows->count(), 'what' => __('livestock.records.'.$rows[0]->kind, [], 'bn')], 'bn'), meta: array_filter(['reason' => $reason, 'day' => $rows[0]->done_on->toDateString(), 'voucher' => $voucher?->number]), business: (string) $rows[0]->business_id);
            $record->setRawAttributes($record->fresh()->getAttributes(), true);
        });
    }

    /** The next day of a record is not needed any more; again() of the same record is undone with $drop false. */
    public static function dropNext(LivestockRecord $record, bool $drop = true): void
    {
        DB::transaction(function () use ($record, $drop) {
            Heads::lock($record->unitRow);
            $row = LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereKey($record->getKey())->firstOrFail();

            if ($row->next_on === null || $row->answered_by !== null || ($row->next_dropped_at !== null) === $drop) {
                return;
            }

            $row->forceFill(['next_dropped_at' => $drop ? now() : null])->save();
            Care::plan($row);
        });
    }

    /**
     * What may not be sold or eaten yet, because the days after a medicine
     * are not over: of an animal, of a batch (with what was given to the whole
     * pond or group), or of a pond with all its batches. The last day of each
     * thing, the latest record first; empty when nothing waits.
     *
     * @return array<string, array{until: string, medicine: string, record_id: string}> milk|meat|eggs|fish => last day not to sell (Y-m-d)
     */
    public static function waiting(LivestockUnit $unit, ?LivestockBatch $batch = null, ?string $day = null): array
    {
        return self::waitingMany([(string) $unit->getKey()], $day)[Units::key($unit, $batch)] ?? [];
    }

    /**
     * The same for many units at once, by Units::key(); what was given to a
     * whole pond or group stands at each of its batches too.
     *
     * @param  list<string>  $unitIds
     * @return array<string, array<string, array{until: string, medicine: string, record_id: string}>>
     */
    public static function waitingMany(array $unitIds, ?string $day = null): array
    {
        $day ??= LivestockSettings::today();
        $rows = $unitIds === [] ? collect() : LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_unit_id', $unitIds)->where('wait_until', '>=', $day)->where('done_on', '<=', $day)->orderBy('done_on')->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $batches = LivestockBatch::query()->withoutGlobalScope('business')->whereIn('livestock_unit_id', $rows->pluck('livestock_unit_id')->unique())->get(['id', 'livestock_unit_id'])->groupBy('livestock_unit_id');
        $out = [];

        foreach ($rows as $row) {
            $unitKey = 'u-'.$row->livestock_unit_id;
            $keys = $row->livestock_batch_id !== null ? [$unitKey, 'b-'.$row->livestock_batch_id] : [$unitKey, ...($batches[$row->livestock_unit_id] ?? collect())->map(fn ($b) => 'b-'.$b->id)->all()];

            foreach (self::WAIT as $what) {
                $until = $row->detail('wait.'.$what);

                foreach ($until === null || $until < $day ? [] : $keys as $key) {
                    if (! isset($out[$key][$what]) || $out[$key][$what]['until'] < $until) {
                        $out[$key][$what] = ['until' => $until, 'medicine' => (string) $row->detail('name', ''), 'record_id' => (string) $row->getKey()];
                    }
                }
            }
        }

        return $out;
    }

    /** Kinds of record that make sense here. @return list<string> */
    public static function kindsFor(LivestockUnit $unit, ?LivestockBatch $batch = null): array
    {
        if ($unit->isPond()) {
            // The water is made ready before the first fish; the rest needs a cycle.
            return $batch === null ? ['water', 'note'] : ['feed', 'weight', 'death', 'water', 'treatment', 'note'];
        }

        $milk = LivestockSettings::givesMilk($unit->kind) && $unit->sex !== 'male' ? ['milk'] : [];

        if ($unit->isAnimal()) {
            return ['feed', ...$milk, 'treatment', 'vaccine', 'worming', 'weight', ...($unit->sex === 'male' ? [] : ['breeding', 'birth']), 'death', 'note'];
        }

        return $batch === null ? ['note'] : ['feed', ...(LivestockSettings::givesEggs($unit->kind) ? ['drink', 'eggs'] : []), ...$milk, 'death', 'treatment', 'vaccine', 'worming', 'weight', 'birth', 'note'];
    }

    /** What has to wait after a medicine here. @return list<string> */
    public static function waitsFor(LivestockUnit $unit): array
    {
        if ($unit->isPond()) {
            return ['fish'];
        }

        return array_values(array_filter(self::WAIT, fn (string $w) => match ($w) {
            'milk' => LivestockSettings::givesMilk($unit->kind) && $unit->sex !== 'male',
            'eggs' => ! $unit->isAnimal() && LivestockSettings::givesEggs($unit->kind),
            'meat' => true,
            default => false,
        }));
    }

    /**
     * Deaths of one day above the usual (setting: 2% of a flock of 50 or
     * more). Only a reason to tell the office, no diagnosis.
     *
     * @return array{day: string, dead: int, of: int}|null the latest such day of the last week
     */
    public static function manyDeaths(LivestockBatch $batch, ?string $today = null): ?array
    {
        $today ??= LivestockSettings::today();
        $from = CarbonImmutable::parse($today)->subDays(6)->toDateString();
        $days = DB::table('livestock_records')->where('livestock_batch_id', $batch->getKey())->whereNull('cancelled_at')->where('kind', LivestockRecord::DEATH)->where('why', 'dead')->whereBetween('done_on', [$from, $today])
            ->groupBy('done_on')->orderByDesc('done_on')->selectRaw('done_on, -sum(heads)::bigint as dead')->get();

        foreach ($days as $d) {
            $day = substr((string) $d->done_on, 0, 10);
            // Who was there that morning, and what came that day.
            $of = (int) DB::table('livestock_records')->where('livestock_batch_id', $batch->getKey())->whereNull('cancelled_at')->where(fn ($q) => $q->where('done_on', '<', $day)->orWhere(fn ($w) => $w->where('done_on', $day)->where('heads', '>', 0)))->sum('heads');

            if ($of >= (int) LivestockSettings::get('deaths.least') && (int) $d->dead * 100 >= $of * (float) LivestockSettings::get('deaths.pct')) {
                return ['day' => $day, 'dead' => (int) $d->dead, 'of' => $of];
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function details(string $kind, array $data): array
    {
        $words = ['note' => 500];
        $words += match ($kind) {
            'feed' => ['name' => 100],
            'treatment', 'vaccine', 'worming' => ['name' => 120, 'seen' => 300, 'dose' => 120, 'by_whom' => 100, 'entry_id' => 36],
            'breeding' => ['name' => 100, 'by_whom' => 100],
            'death' => ['cause' => 200],
            'water' => ['name' => 100, 'work' => 12, 'seen' => 300, 'by_whom' => 100],
            'note' => ['look' => 20],
            default => [],
        };
        $out = ['late' => ($data['late'] ?? false) ? true : null];

        foreach ($words as $key => $most) {
            $out[$key] = filled($data[$key] ?? null) ? mb_substr(trim((string) $data[$key]), 0, $most) : null;
        }

        $out += match ($kind) {
            // "at" (batch 35, M58.02): the row is of this one time of the day, so a 0 there is a number and the other time is still open.
            'milk' => ['morning' => (float) ($data['morning'] ?? 0), 'evening' => (float) ($data['evening'] ?? 0), 'at' => in_array($data['at'] ?? null, ['morning', 'evening'], true) ? $data['at'] : null],
            'eggs' => ['broken' => ((int) ($data['broken'] ?? 0)) ?: null, 'small' => ((int) ($data['small'] ?? 0)) ?: null, 'time' => in_array($data['time'] ?? null, self::EGG_TIMES, true) ? $data['time'] : null],
            // How it was found and the inches of the tape (batch 36, M59.03): a weight by tape or by eye is an estimate.
            'weight' => ['sample' => ((int) ($data['sample'] ?? 0)) ?: null, 'how' => in_array($data['how'] ?? null, self::WEIGHED, true) ? $data['how'] : null, 'girth' => ((float) ($data['girth'] ?? 0)) ?: null, 'length' => ((float) ($data['length'] ?? 0)) ?: null],
            'birth' => ['dead_born' => ((int) ($data['dead_born'] ?? 0)) ?: null],
            'feed' => ['kg' => ((float) ($data['kg'] ?? 0)) ?: null, 'morning' => ((float) ($data['morning'] ?? 0)) ?: null],
            default => [],
        };

        if (in_array($kind, Care::KINDS, true) && filled($data['next_on'] ?? null)) {
            $out['remind_days'] = (int) ($data['remind_days'] ?? LivestockSettings::get('remind_days'));
        }

        if (in_array($kind, ['treatment', 'vaccine', 'worming', 'water'], true)) {
            $wait = [];

            foreach (self::WAIT as $what) {
                $days = (int) ($data['wait'][$what] ?? 0);

                if ($days > 0) {
                    $wait[$what] = CarbonImmutable::parse((string) $data['done_on'])->addDays($days)->toDateString();
                }
            }

            $out['wait'] = $wait === [] ? null : $wait;
        }

        return array_filter($out, fn ($v) => $v !== null);
    }

    /** This record is what an earlier one had announced (the second dose, the calf). */
    private static function answer(LivestockRecord $record, ?string $firstId): void
    {
        if (blank($firstId)) {
            return;
        }

        $first = Care::due()->whereKey($firstId)->whereKeyNot($record->getKey())->where('livestock_unit_id', $record->livestock_unit_id)->where('livestock_batch_id', $record->livestock_batch_id)->first();

        if ($first === null) {
            throw new LivestockException('answers', [], 'answers');
        }

        $first->forceFill(['answered_by' => $record->getKey()])->save();
        Care::plan($first);
    }

    private static function fish(?LivestockBatch $batch, ?string $kindId): ?string
    {
        if ($batch === null || blank($kindId)) {
            return null;
        }

        return (string) ($batch->kinds()->whereKey($kindId)->first() ?? throw new LivestockException('kind', [], 'kind_id'))->getKey();
    }

    /** @param array<string, mixed> $data */
    private static function voucher(LivestockUnit $unit, ?LivestockBatch $batch, string $kind, array $data, ?string $userId): ?Voucher
    {
        $source = $data['source'] ?? 'none';

        if ($source === 'none') {
            return null;
        }

        $business = Business::query()->findOrFail($unit->business_id);
        $code = (string) LivestockSettings::heading($kind);
        $heading = SystemAccounts::ensure($business, $code);
        $what = filled($data['name'] ?? null) ? (string) $data['name'] : (string) __('livestock.records.'.$kind, [], 'bn');
        $note = mb_substr((string) __('livestock.voucher_note', ['what' => $what, 'who' => $batch !== null ? $unit->asset->name.': '.$batch->operation->title : $unit->label()], 'bn'), 0, 500);

        if ($source === 'bought') {
            $cost = (int) ($data['cost_paisa'] ?? 0);

            if ($cost <= 0) {
                throw new LivestockException('cost', [], 'cost');
            }

            $due = ($data['pay'] ?? 'now') === 'due';

            if ($due && blank($data['party_id'] ?? null)) {
                throw new LivestockException('due_party', [], 'party_id');
            }

            return CategoryVouchers::record($business, 'expense', Units::dims($unit, $batch) + [
                'voucher_date' => $data['done_on'], 'party_id' => ($data['party_id'] ?? null) ?: null, 'notes' => $note,
                'lines' => [['account_id' => (string) $heading->getKey(), 'amount_paisa' => $cost, 'description' => mb_substr($what, 0, 200)]],
                'payments' => $due ? [] : [['account_id' => (string) $data['payment_account_id'], 'amount_paisa' => $cost]],
            ], $userId);
        }

        $item = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['item_id'] ?? null);

        if ($item === null || $item->item_type === 'service' || ! $item->track_stock) {
            throw new LivestockException('item', [], 'item_id');
        }
        if (! StockLocation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($data['stock_location_id'] ?? null)->active()->exists()) {
            throw new LivestockException('store', [], 'stock_location_id');
        }

        StockAccounts::ensureBooks($business);
        $size = Num::parse((string) $data['qty'], Num::QTY);

        if ($size <= 0) {
            throw new LivestockException('stock_line', [], 'qty');
        }

        $cost = OutCosts::preview($business, [['item_id' => (string) $item->getKey(), 'qty_base' => $size]])[0];

        return Vouchers::create($business, 'livestock_use', ['voucher_date' => $data['done_on'], 'asset_id' => (string) $unit->asset_id, 'operation_id' => $batch?->operation_id, 'notes' => $note], [[
            'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $item->getKey(), 'stock_location_id' => (string) $data['stock_location_id'], 'asset_id' => (string) $unit->asset_id, 'operation_id' => $batch?->operation_id,
            'qty' => Num::format($size, Num::QTY), 'unit_id' => $item->base_unit_id, 'factor' => Num::format(Num::parse('1', Num::FACTOR), Num::FACTOR), 'qty_base' => Num::format($size, Num::QTY), 'amount_paisa' => $cost, 'rate_paisa' => OutCosts::rate($cost, $size),
            'meta' => ['expense_code' => $code, 'confirm_expired' => true],
        ]], $userId);
    }

    /**
     * The one voucher of writeMany(), and what each animal's or pond's part cost.
     *
     * @param  Collection<int, LivestockUnit>  $units
     * @param  array<string, LivestockBatch|null>  $batches  by unit
     * @param  array<string, mixed>  $data
     * @param  list<int>  $weights
     * @param  list<int>|null  $qty  in units of Num::QTY
     * @return array{0: ?Voucher, 1: list<int>|null}
     */
    private static function groupVoucher(Collection $units, array $batches, string $kind, array $data, array $weights, ?array $qty, ?string $userId): array
    {
        $source = $data['source'] ?? 'none';

        if ($source === 'none') {
            return [null, null];
        }

        $business = Business::query()->findOrFail($units[0]->business_id);
        $code = (string) LivestockSettings::heading($kind);
        $heading = SystemAccounts::ensure($business, $code);
        $what = filled($data['name'] ?? null) ? (string) $data['name'] : (string) __('livestock.records.'.$kind, [], 'bn');
        $note = mb_substr((string) __('livestock.voucher_note', ['what' => $what, 'who' => __('livestock.many'.($units[0]->isPond() ? '_ponds' : ''), ['n' => strtr((string) $units->count(), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])], 'bn')], 'bn'), 0, 500);

        if ($source === 'bought') {
            $total = (int) ($data['cost_paisa'] ?? 0);

            if ($total < $units->count()) {
                throw new LivestockException('cost', [], 'cost');
            }

            $due = ($data['pay'] ?? 'now') === 'due';

            if ($due && blank($data['party_id'] ?? null)) {
                throw new LivestockException('due_party', [], 'party_id');
            }

            $costs = self::split($total, $weights);
            $lines = [];

            foreach ($units as $i => $unit) {
                $costs[$i] <= 0 || $lines[] = ['account_id' => (string) $heading->getKey(), 'amount_paisa' => $costs[$i], 'description' => mb_substr($unit->asset->name.': '.$what, 0, 200)] + Units::dims($unit, $batches[(string) $unit->getKey()]);
            }

            return [CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $data['done_on'], 'party_id' => ($data['party_id'] ?? null) ?: null, 'notes' => $note, 'lines' => $lines, 'herd' => count($lines),
                'payments' => $due ? [] : [['account_id' => (string) $data['payment_account_id'], 'amount_paisa' => $total]],
            ], $userId), $costs];
        }

        $item = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['item_id'] ?? null);

        if ($item === null || $item->item_type === 'service' || ! $item->track_stock) {
            throw new LivestockException('item', [], 'item_id');
        }
        if (! StockLocation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($data['stock_location_id'] ?? null)->active()->exists()) {
            throw new LivestockException('store', [], 'stock_location_id');
        }
        if ($qty === null || min($qty) <= 0) {
            throw new LivestockException('stock_line', [], 'qty');
        }

        StockAccounts::ensureBooks($business);
        $guess = OutCosts::preview($business, array_map(fn (int $q) => ['item_id' => (string) $item->getKey(), 'qty_base' => $q], $qty));
        $lines = [];

        foreach ($units as $i => $unit) {
            $size = Num::format($qty[$i], Num::QTY);
            $lines[] = [
                'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $item->getKey(), 'stock_location_id' => (string) $data['stock_location_id'], 'asset_id' => (string) $unit->asset_id, 'operation_id' => $batches[(string) $unit->getKey()]?->operation_id,
                'qty' => $size, 'unit_id' => $item->base_unit_id, 'factor' => Num::format(Num::parse('1', Num::FACTOR), Num::FACTOR), 'qty_base' => $size, 'amount_paisa' => $guess[$i], 'rate_paisa' => OutCosts::rate($guess[$i], $qty[$i]),
                'meta' => ['expense_code' => $code, 'confirm_expired' => true],
            ];
        }

        $voucher = Vouchers::create($business, 'livestock_use', ['voucher_date' => $data['done_on'], 'notes' => $note], $lines, $userId);

        // What each part cost is what the stock says.
        return [$voucher, collect($voucher->getRelation('movements'))->values()->map(fn ($m) => abs((int) $m->total_cost_paisa))->all()];
    }

    private static function said(string $what, LivestockRecord $record): string
    {
        return (string) __('livestock.audit.'.$what, ['who' => ($record->batch ?? $record->unitRow->loadMissing('asset'))->label(), 'what' => __('livestock.records.'.$record->kind, [], 'bn')], 'bn');
    }
}
