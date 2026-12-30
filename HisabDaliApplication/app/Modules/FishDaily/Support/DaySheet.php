<?php

namespace App\Modules\FishDaily\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\Records;
use App\Modules\PoultryDaily\Support\DaySheet as PoultrySheet;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.03 The sheet of the evening for every pond with fish: feed, dead, how
 * the water looks and a word. All of it is written or nothing.
 *
 * The way of PoultryDaily\Support\DaySheet, whose reading of a day is used
 * here: a field that says the same writes nothing (a form sent twice is one
 * day), a changed one cancels the old record and writes a new one in the same
 * transaction, an emptied one cancels it, and nothing is overwritten that
 * somebody else changed since. Feed that was given to several ponds at once
 * is one paper of all of them, so it is shown here and changed on its own
 * page. Lock order: the ponds by id, then stock and books.
 *
 * Added by hand (batch 47).
 */
final class DaySheet
{
    /** Field of the sheet => kind of record. */
    public const FIELDS = ['feed' => 'feed', 'dead' => 'death', 'note' => 'note'];

    /** What stands there on a day. @param list<string> $batchIds @return array<string, array<string, Collection<int, LivestockRecord>>> by batch, then by field */
    public static function written(array $batchIds, string $day): array
    {
        return PoultrySheet::written($batchIds, $day);
    }

    /** May this field be changed here: one record of this pond alone. @param Collection<int, LivestockRecord> $there */
    public static function single(Collection $there): bool
    {
        return $there->isEmpty() || ($there->count() === 1 && (int) $there->first()->detail('group', 1) < 2);
    }

    public static function firstDay(): string
    {
        return CarbonImmutable::parse(FishDailySettings::today())->subDays((int) FishDailySettings::get('back_days'))->toDateString();
    }

    /**
     * $rows: id of the cycle => [feed, unit, from, name, morning, cost_paisa,
     * pay, payment_account_id, party_id, dead, kind_id, cause, look, note,
     * was => [field => id of the record shown]]. A field that is not there was
     * not on the form; "" was left empty.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  bool  $all  may change what others wrote
     * @return int fields that were written, changed or taken back
     *
     * @throws FishDailyException back_too_far, cycle, changed, not_yours, sheet, and those of Vouchers and Stock
     */
    public static function save(Business $business, string $day, ?string $storeId, ?float $bag, array $rows, bool $all, string $userId): int
    {
        if ($day < self::firstDay() || $day > FishDailySettings::today()) {
            throw new FishDailyException('back_too_far', ['n' => Display::number((int) FishDailySettings::get('back_days'))], 'day');
        }

        return DB::transaction(function () use ($business, $day, $storeId, $bag, $rows, $all, $userId) {
            $batches = Ponds::running($business, $day)->whereIn('id', array_map(strval(...), array_keys($rows)))->sortBy('livestock_unit_id')->values();
            $batches->count() === count($rows) || throw new FishDailyException('cycle', [], 'rows');
            $batches->each(fn (LivestockBatch $b) => Heads::lock($b->unit));
            $written = self::written($batches->map(fn (LivestockBatch $b) => (string) $b->getKey())->all(), $day);
            $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['baseUnit', 'packUnit'])->whereIn('id', array_filter(array_map(fn (array $r) => Str::isUuid($r['from'] ?? '') ? $r['from'] : null, $rows)))->get()->keyBy(fn (Item $i) => (string) $i->getKey());
            $done = 0;

            foreach ($batches as $batch) {
                $id = (string) $batch->getKey();
                $who = Ponds::name($batch);

                try {
                    foreach (self::wanted($rows[$id], $items, $bag, $storeId) as $field => $want) {
                        $done += self::put($batch, $day, $field, $want, $written[$id][$field], (string) ($rows[$id]['was'][$field] ?? ''), $all, $userId, $who) ? 1 : 0;
                    }
                } catch (LivestockException|FishDailyException $e) {
                    $own = $e instanceof FishDailyException && in_array($e->reason, ['changed', 'not_yours'], true);

                    throw $own ? $e : new FishDailyException('sheet', ['who' => $who, 'why' => $e->userMessage()], $e->field === 'bag_kg' ? 'bag_kg' : 'rows.'.$id);
                }
            }

            return $done;
        });
    }

    // ------------------------------------------------------------------ steps

    /** One field against what stands there. Says whether anything changed. @param array<string, mixed>|null $want @param Collection<int, LivestockRecord> $there */
    private static function put(LivestockBatch $batch, string $day, string $field, ?array $want, Collection $there, string $was, bool $all, string $userId, string $who): bool
    {
        if (! self::single($there)) {
            return false; // shown only
        }

        $now = $there->first();
        $id = (string) $now?->getKey();

        // How it was paid for stays as it was when the form does not say.
        if (($want['source'] ?? null) === 'bought') {
            $want += ($now !== null && PoultrySheet::source($now) === 'bought' ? $now->getRelation('sheetPay') : []) + ['pay' => 'now', 'payment_account_id' => null, 'party_id' => null];
        }
        // Nothing typed, and nothing there or something he did not see.
        if ($want === null && ($now === null || $was !== $id)) {
            return false;
        }
        if ($want !== null && $now !== null && self::same($now, $field, $want)) {
            return false;
        }
        if ($was !== $id) {
            throw new FishDailyException('changed', ['who' => $who], 'rows.'.$batch->getKey());
        }

        if ($now !== null) {
            if (! $all && (string) $now->created_by !== $userId) {
                throw new FishDailyException('not_yours', ['who' => $who], 'rows.'.$batch->getKey());
            }

            // Money and stock go back: where the owner wants to do that himself, here too.
            $now->voucher_id === null || VoucherAccess::assertMayTakeBack();
            Records::cancel($now, (string) __('fish_daily.fixed_reason', [], 'bn'), $userId);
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
        $close = fn (?float $a, ?float $b) => abs((float) $a - (float) $b) < 0.0005;

        return match ($field) {
            'dead' => -$now->heads === (int) $want['heads'] && $words('cause') && (string) $now->livestock_batch_kind_id === (string) ($want['kind_id'] ?? ''),
            'note' => $words('note') && $words('look'),
            default => $close(Feed::kilos($now), $want['kg']) && $close($now->detail('morning'), $want['morning']) && $words('name') && PoultrySheet::source($now) === $want['source']
                && ($want['source'] !== 'stock' || (string) $now->getRelation('sheetItem') === (string) $want['item_id'])
                && ($want['source'] !== 'bought' || ((int) $now->cost_paisa === (int) $want['cost_paisa'] && self::samePay($now->getRelation('sheetPay'), $want))),
        };
    }

    /** Paid from the same place, or owed to the same person. @param array<string, ?string> $was @param array<string, mixed> $want */
    private static function samePay(array $was, array $want): bool
    {
        return $was['pay'] === $want['pay'] && (string) $was['party_id'] === (string) $want['party_id'] && ($was['pay'] === 'due' || (string) $was['payment_account_id'] === (string) $want['payment_account_id']);
    }

    /**
     * What the row says, by field, as Records::write() takes it; null for an
     * empty one. The dead last: a fish that died that day still ate before.
     *
     * @param  array<string, mixed>  $r
     * @param  Collection<string, Item>  $items
     * @return array<string, array<string, mixed>|null>
     */
    private static function wanted(array $r, Collection $items, ?float $bag, ?string $storeId): array
    {
        $out = [];

        if (array_key_exists('feed', $r)) {
            $out['feed'] = (float) $r['feed'] > 0 ? Feed::data($r, $items[(string) ($r['from'] ?? '')] ?? null, $bag, $storeId) : null;
        }
        if (array_key_exists('note', $r) || array_key_exists('look', $r)) {
            $out['note'] = filled($r['note'] ?? null) || filled($r['look'] ?? null) ? ['note' => $r['note'] ?? null, 'look' => $r['look'] ?? null] : null;
        }
        if (array_key_exists('dead', $r)) {
            $out['dead'] = (int) $r['dead'] > 0 ? ['heads' => (int) $r['dead'], 'cause' => $r['cause'] ?? null, 'kind_id' => $r['kind_id'] ?? null] : null;
        }

        return $out;
    }
}
