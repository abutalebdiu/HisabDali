<?php

namespace App\Modules\PoultryDaily\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Support\Facts;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryFlocks\Support\PoultryException;
use App\Modules\PoultryFlocks\Support\PoultrySettings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M57.02 The evening sheet of a poultry farm: feed, water, dead, weight and
 * a word for every flock, in one save. All of it is written or nothing.
 *
 *  - What stands there already is shown, and the sheet is saved against it:
 *    a field that says the same writes nothing (so a form sent twice is one
 *    day), a changed one cancels the old record and writes a new one in the
 *    same transaction, an emptied one cancels it.
 *  - Every field carries the id of the record it was filled from. When
 *    somebody else has changed it since, nothing is overwritten.
 *  - Several records of one kind on a day (feed of two kinds) are shown, not
 *    changed here: they have pages of their own.
 *  - Lock order: the units by id, then stock and books (as Livestock).
 *
 * Added by hand (batch 35).
 */
final class DaySheet
{
    /** Field of the sheet => kind of record. */
    public const FIELDS = ['feed' => 'feed', 'water' => 'drink', 'dead' => 'death', 'lost' => 'death', 'weight' => 'weight', 'note' => 'note'];

    /** Units of the sheet for feed. */
    public const UNITS = ['kg', 'bag'];

    /**
     * What stands there for these flocks on a day.
     *
     * @param  list<string>  $batchIds
     * @return array<string, array<string, Collection<int, LivestockRecord>>> by batch, then by field; with item_id on records of feed out of the store, and how feed was paid for (sheetPay)
     */
    public static function written(array $batchIds, string $day): array
    {
        $rows = $batchIds === [] ? collect() : LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_batch_id', $batchIds)->where('done_on', $day)->whereIn('kind', array_unique(array_values(self::FIELDS)))->orderBy('created_at')->orderBy('line_no')->get();
        $lines = $rows->whereNotNull('voucher_id')->isEmpty() ? collect() : VoucherLine::query()->withoutGlobalScope('business')->join('vouchers as v', 'v.id', '=', 'voucher_lines.voucher_id')->whereIn('voucher_lines.voucher_id', $rows->pluck('voucher_id')->filter())->get(['voucher_lines.voucher_id', 'line_kind', 'item_id', 'account_id', 'v.party_id'])->groupBy('voucher_id');
        $out = array_fill_keys($batchIds, array_fill_keys(array_keys(self::FIELDS), collect()));

        foreach ($rows as $r) {
            $field = match ($r->kind) {
                'drink' => 'water',
                'death' => $r->why === 'lost' ? 'lost' : 'dead',
                default => $r->kind,
            };
            $mine = $lines[$r->voucher_id] ?? collect();
            $paid = $mine->firstWhere('line_kind', VoucherLine::PAYMENT);
            $r->setRelation('sheetItem', $mine->firstWhere('line_kind', VoucherLine::ITEM)?->item_id);
            $r->setRelation('sheetPay', ['pay' => $paid === null ? 'due' : 'now', 'payment_account_id' => $paid?->account_id, 'party_id' => $mine->first()?->party_id]);
            $out[(string) $r->livestock_batch_id][$field] = $out[(string) $r->livestock_batch_id][$field]->concat([$r]);
        }

        return $out;
    }

    /** none, stock or bought: where the feed of a record came from. */
    public static function source(LivestockRecord $record): string
    {
        return $record->voucher_id === null ? 'none' : ($record->getRelation('sheetItem') !== null ? 'stock' : 'bought');
    }

    /** Feed of a record as the field shows it: in kg, and in bags where the store counts bags. */
    public static function shown(?LivestockRecord $feed): ?float
    {
        return $feed?->qty === null ? null : round(Facts::kilos($feed->unit, $feed->qty) ?? (float) $feed->qty, 3);
    }

    /** First day that may be written here. */
    public static function firstDay(): string
    {
        return CarbonImmutable::parse(PoultrySettings::today())->subDays((int) PoultrySettings::get('back_days'))->toDateString();
    }

    /**
     * $rows: id of the flock => [feed, unit (kg|bag), from (""|"bought"|item
     * id), cost_paisa, pay, payment_account_id, party_id, water, dead, lost,
     * cause, weight, sample, note, was => [field => id of the record shown]].
     * A field that is not there (null) was not on the form; "" was left empty.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  bool  $all  may change what others wrote
     * @return int fields that were written, changed or taken back
     *
     * @throws PoultryException back_too_far, flock, changed, not_yours, sheet, weight, cost, and those of Vouchers and Stock
     */
    public static function save(Business $business, string $day, ?string $storeId, array $rows, bool $all, string $userId): int
    {
        if ($day < self::firstDay() || $day > PoultrySettings::today()) {
            throw new PoultryException('back_too_far', ['n' => Display::number((int) PoultrySettings::get('back_days'))], 'day');
        }

        return DB::transaction(function () use ($business, $day, $storeId, $rows, $all, $userId) {
            $batches = Flocks::running($business)->whereIn('id', array_map('strval', array_keys($rows)))->sortBy('livestock_unit_id')->values();

            if ($batches->count() !== count($rows)) {
                throw new PoultryException('flock', [], 'rows');
            }

            $batches->unique('livestock_unit_id')->each(fn (LivestockBatch $b) => Heads::lock($b->unit));
            $written = self::written($batches->map(fn (LivestockBatch $b) => (string) $b->getKey())->all(), $day);
            $bag = FarmChoices::of($business)['bag_kg'];
            $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['baseUnit', 'packUnit'])->whereIn('id', array_filter(array_map(fn (array $r) => Str::isUuid($r['from'] ?? '') ? $r['from'] : null, $rows)))->get()->keyBy(fn (Item $i) => (string) $i->getKey());
            $done = 0;

            foreach ($batches as $batch) {
                $id = (string) $batch->getKey();
                $who = Flocks::name($batch);

                try {
                    $wanted = self::wanted($rows[$id], $who, $items, $bag, $storeId);

                    // Heads last: a bird that died that day still ate before.
                    foreach (['feed', 'water', 'weight', 'note', 'dead', 'lost'] as $field) {
                        if (array_key_exists($field, $wanted)) {
                            $done += self::put($batch, $day, $field, $wanted[$field], $written[$id][$field], (string) ($rows[$id]['was'][$field] ?? ''), $all, $userId, $who) ? 1 : 0;
                        }
                    }
                } catch (LivestockException $e) {
                    throw new PoultryException('sheet', ['who' => $who, 'why' => $e->userMessage()], 'rows.'.$id);
                } catch (PoultryException $e) {
                    throw new PoultryException($e->reason, $e->values, 'rows.'.$id);
                }
            }

            return $done;
        });
    }

    // ------------------------------------------------------------------ steps

    /** One field against what stands there. Says whether anything changed. @param array<string, mixed>|null $want @param Collection<int, LivestockRecord> $there */
    private static function put(LivestockBatch $batch, string $day, string $field, ?array $want, Collection $there, string $was, bool $all, string $userId, string $who): bool
    {
        if ($there->count() > 1) {
            return false; // shown only
        }

        $now = $there->first();
        $id = (string) $now?->getKey();

        // What the form did not say of feed stays as it was: its name, and how it was paid for.
        if ($field === 'feed' && $want !== null && $now !== null && self::source($now) === $want['source']) {
            $want += ['name' => $now->detail('name')];
            $want['source'] === 'bought' && $want += $now->getRelation('sheetPay');
        }
        if (($want['source'] ?? null) === 'bought') {
            $want += ['pay' => 'now', 'payment_account_id' => null, 'party_id' => null];
        }

        // Nothing typed, and nothing there or something he did not see.
        if ($want === null && ($now === null || $was !== $id)) {
            return false;
        }
        if ($want !== null && $now !== null && self::same($now, $field, $want)) {
            return false;
        }
        if ($was !== $id) {
            throw new PoultryException('changed', ['who' => $who]);
        }

        if ($now !== null) {
            if (! $all && (string) $now->created_by !== $userId) {
                throw new PoultryException('not_yours', ['who' => $who]);
            }

            // Money and stock go back: where the owner wants to do that himself, here too.
            $now->voucher_id === null || VoucherAccess::assertMayTakeBack();
            Records::cancel($now, (string) __('poultry_daily.fixed_reason', [], 'bn'), $userId);
        }
        if ($want !== null) {
            Records::write($batch->unit, $batch, self::FIELDS[$field], $want + ['form_key' => (string) Str::uuid(), 'done_on' => $day], $userId);
        }

        return true;
    }

    /** @param array<string, mixed> $want */
    private static function same(LivestockRecord $now, string $field, array $want): bool
    {
        $words = fn (string $key) => trim((string) ($want[$key] ?? '')) === trim((string) $now->detail($key, ''));
        $qty = fn () => abs((float) $now->qty - (float) ($want['qty'] ?? 0)) < 0.0005;

        return match ($field) {
            'dead', 'lost' => -$now->heads === (int) $want['heads'] && ($field === 'lost' || $words('cause')),
            'weight' => $qty() && (int) $now->detail('sample', 0) === (int) ($want['sample'] ?? 0),
            'note' => $words('note'),
            'feed' => $qty() && self::source($now) === $want['source'] && ($want['source'] !== 'stock' || (string) $now->getRelation('sheetItem') === (string) $want['item_id']) && ($want['source'] !== 'bought' || ((int) $now->cost_paisa === (int) $want['cost_paisa'] && self::samePay($now->getRelation('sheetPay'), $want))),
            default => $qty(),
        };
    }

    /** Paid from the same place, or owed to the same person. @param array<string, ?string> $was @param array<string, mixed> $want */
    private static function samePay(array $was, array $want): bool
    {
        return $was['pay'] === $want['pay'] && (string) $was['party_id'] === (string) $want['party_id'] && ($was['pay'] === 'due' || (string) $was['payment_account_id'] === (string) $want['payment_account_id']);
    }

    /**
     * What the row says, by field, as Records::write() takes it; null for an empty one.
     *
     * @param  array<string, mixed>  $r
     * @param  Collection<string, Item>  $items
     * @return array<string, array<string, mixed>|null>
     */
    private static function wanted(array $r, string $who, Collection $items, float $bag, ?string $storeId): array
    {
        $out = [];
        $some = fn (string $key) => (float) ($r[$key] ?? 0) > 0;

        if (array_key_exists('feed', $r)) {
            $out['feed'] = $some('feed') ? self::feed($r, $who, $items, $bag, $storeId) : null;
        }
        if (array_key_exists('water', $r)) {
            $out['water'] = $some('water') ? ['qty' => (string) $r['water']] : null;
        }
        if (array_key_exists('weight', $r)) {
            if (! $some('weight') && $some('sample')) {
                throw new PoultryException('weight', ['who' => $who]);
            }

            $out['weight'] = $some('weight') ? ['qty' => (string) $r['weight'], 'sample' => (int) ($r['sample'] ?? 0)] : null;
        }
        if (array_key_exists('note', $r)) {
            $out['note'] = filled($r['note']) ? ['note' => (string) $r['note']] : null;
        }
        if (array_key_exists('dead', $r)) {
            $out['dead'] = $some('dead') ? ['heads' => (int) $r['dead'], 'cause' => $r['cause'] ?? null] : null;
        }
        if (array_key_exists('lost', $r)) {
            $out['lost'] = $some('lost') ? ['heads' => (int) $r['lost'], 'lost' => true] : null;
        }

        return $out;
    }

    /** @param array<string, mixed> $r @param Collection<string, Item> $items @return array<string, mixed> */
    private static function feed(array $r, string $who, Collection $items, float $bag, ?string $storeId): array
    {
        $from = (string) ($r['from'] ?? '');
        $qty = (float) $r['feed'];
        $bags = ($r['unit'] ?? 'kg') === 'bag';
        $kg = $bags ? $qty * $bag : $qty;

        if ($from === '') {
            return ['source' => 'none', 'qty' => (string) round($kg, 3), 'unit' => 'kg'];
        }
        if ($from === 'bought') {
            if ((int) ($r['cost_paisa'] ?? 0) < 1) {
                throw new PoultryException('cost', ['who' => $who]);
            }

            return ['source' => 'bought', 'qty' => (string) round($kg, 3), 'unit' => 'kg', 'cost_paisa' => (int) $r['cost_paisa']] + array_intersect_key($r, array_flip(['payment_account_id', 'party_id'])) + (filled($r['pay'] ?? null) ? ['pay' => $r['pay']] : []);
        }

        $item = $items[$from] ?? throw new LivestockException('item', [], 'item_id');
        $size = (float) $item->pack_factor > 0 && $item->packUnit?->key === 'bag' ? (float) $item->pack_factor : $bag;
        $one = Facts::kilos($item->baseUnit?->key, 1);
        // In the unit the store counts in: kg, bags, or maund and other weights; anything else as it was typed.
        $base = match ($item->baseUnit?->key) {
            'kg' => $bags ? $qty * $size : $qty,
            'bag' => $bags ? $qty : $qty / $bag,
            default => $one === null ? $qty : ($bags ? $qty * $bag : $qty) / $one,
        };

        return ['source' => 'stock', 'qty' => (string) round($base, 3), 'item_id' => $from, 'stock_location_id' => $storeId, 'name' => $item->name];
    }
}
