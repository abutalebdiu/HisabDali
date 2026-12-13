<?php

namespace App\Modules\Harvests\Support;

use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\Operation;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Operations\Support\OperationSettings;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\CostMath;
use App\Modules\Stock\Support\Costing;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Numbers;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\StockSettings;
use App\Modules\Stock\Support\Stores;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * M08.01 / M08.03 Saving, reversing and correcting a harvest, the one way
 * harvest rows are written.
 *
 * create(): inside one transaction
 *  1. the cycle must be a crop cycle of this business, not completed or
 *     abandoned (online: MSG-M41.01-05; from sync it is kept at zero value
 *     with MSG-M08.01-10);
 *  2. the item: main = the cycle's crop/variety item (made on first use);
 *     a sibling variety is refused (MSG-M08.01-05); by-product = typed or
 *     picked, valued at zero (MSG-M13.07-05);
 *  3. the store: chosen, or "মাঠ" made on first use (MSG-M08.03-02); an
 *     archived store is refused (MSG-M08.03-06);
 *  4. the value: BR-M13.07-07 estimate (Costing::estimate);
 *  5. a harvest_in stock movement with the cycle id, and the ledger entry
 *     Dr stock / Cr 5900 with operation_id and asset_id (rule harvest.v1);
 *  6. the cycle moves from planned or active to harvesting.
 *
 * reverse(): stock and ledger reversed (MSG-M08.01-06/-07); refused online
 * when the crop has already left the store (INSUFFICIENT_STOCK) or the
 * cycle is closed (MSG-M08.01-11).
 *
 * correct(): "ঠিক করুন": the new row is saved first (valued as if the old
 * one never was), then the old one reversed, so stock never dips below
 * zero on the way.
 */
final class HarvestService
{
    /** Statuses in which a cycle takes no new entries. */
    public static function closedStatuses(): array
    {
        return class_exists(OperationSettings::class) ? OperationSettings::finalStatuses() : ['completed', 'abandoned', 'cancelled', 'closed'];
    }

    public static function isClosed(Operation $cycle): bool
    {
        return in_array($cycle->status, self::closedStatuses(), true);
    }

    /**
     * @param  array{operation_id: string, line_role: string, item_id?: ?string, item_name?: ?string, qty: string, unit_id: string,
     *               store_id?: ?string, to_field?: bool, harvested_on: string, notes?: ?string, attributes?: array}  $data
     */
    public static function create(
        Business $business,
        array $data,
        string $channel = Posting::ONLINE,
        ?string $userId = null,
        ?Harvest $corrects = null,
        ?string $clientUuid = null,
    ): Harvest {
        $userId ??= Auth::id();
        StockAccounts::ensureBooks($business);

        return DB::transaction(function () use ($business, $data, $channel, $userId, $corrects, $clientUuid) {
            $cycle = Operation::withoutGlobalScope('business')->where('business_id', $business->id)
                ->where('operation_type', Operation::CROP_CYCLE)->lockForUpdate()->findOrFail($data['operation_id']);
            $flags = [];

            if (self::isClosed($cycle)) {
                if ($channel === Posting::ONLINE) {
                    throw new HarvestException(HarvestException::CYCLE_CLOSED, ['name' => $cycle->title]);
                }
                $flags[] = 'after_completion';
            }

            $role = $data['line_role'] === Harvest::BY_PRODUCT ? Harvest::BY_PRODUCT : Harvest::MAIN;
            $item = self::itemFor($business, $cycle, $role, $data);
            $date = (string) $data['harvested_on'];

            $factor = ItemUnits::factor($item, $business, $data['unit_id'] ?? null, $date)
                ?? throw new HarvestException(HarvestException::UNIT, ['item' => $item->name]);
            $qty = Num::parse((string) $data['qty'], Num::QTY);
            $qtyBase = Num::toBase($qty, $factor);

            $store = self::storeFor($business, $data, $flags);

            // The value (BR-M13.07-07): main crop only; zero after completion.
            $estimate = [];
            $amount = 0;
            if ($role === Harvest::MAIN && ! in_array('after_completion', $flags, true)) {
                [$amount, $estimate] = Costing::estimate($business, $cycle, $qtyBase, $corrects?->id);
                if ($corrects && $corrects->isMain() && ! $corrects->isReversed()) {
                    // Valued as if the corrected row were already reversed: its value is not "moved" any more.
                    $estimate['M'] -= $corrects->amount_paisa;
                    $amount = CostMath::harvestEstimate($estimate['C'], $estimate['M'], $qtyBase, $estimate['P'], $estimate['H']);
                }
                if ($amount === 0) {
                    $flags[] = 'no_cost_yet';
                }
            } elseif ($role === Harvest::BY_PRODUCT) {
                $flags[] = 'byproduct_zero';
            }

            $harvest = new Harvest;
            $harvest->forceFill([
                'business_id' => $business->id,
                'number' => Numbers::next($business->id, 'harvests', 'harvest', $date),
                'operation_id' => $cycle->id,
                'asset_id' => $cycle->asset_id,
                'item_id' => $item->id,
                'line_role' => $role,
                'qty' => Num::format($qty, 3),
                'unit_id' => $data['unit_id'],
                'factor' => Num::format($factor, 6),
                'qty_base' => Num::format($qtyBase, 3),
                'stock_location_id' => $store->id,
                'harvested_on' => $date,
                'amount_paisa' => $amount,
                'estimate' => $estimate,
                'attributes' => (array) ($data['attributes'] ?? []),
                'notes' => $data['notes'] ?? null,
                'status' => Harvest::POSTED,
                'flags' => array_values(array_unique($flags)),
                'ref_harvest_id' => $corrects?->id,
                'client_uuid' => $clientUuid,
                'created_by' => $userId,
            ]);
            $harvest->save();

            // M08.02 (batch 7, added by hand): the harvest's lot, new or kept by a correction (Lots module, when present).
            $lots = \App\Modules\Lots\Support\HarvestLots::class;
            $lotKeys = class_exists($lots) ? $lots::lineFor($business, $item, $corrects, $cycle, (array) ($data['attributes'] ?? [])) : [];

            $moved = StockService::move($business, [[
                'item' => $item, 'store' => $store, 'type' => 'harvest_in', 'qty_base' => $qtyBase,
                'qty' => Num::format($qty, 3), 'unit_id' => $data['unit_id'], 'factor' => $factor, 'total_paisa' => $amount,
            ] + $lotKeys], $harvest, $date, operationId: $cycle->id, channel: $channel, userId: $userId);

            if ($lotKeys !== []) {
                $lots::afterCreate($business, $harvest, $moved, $corrects);
            }

            if ($amount > 0) {
                $journal = Posting::post(
                    business: $business,
                    date: $date,
                    lines: [
                        StockAccounts::stockAccount($business, $item) => ['debit' => $amount],
                        StockAccounts::named('crop_cost_moved') => ['credit' => $amount],
                    ],
                    source: $harvest,
                    dimensions: ['operation_id' => $cycle->id, 'asset_id' => $cycle->asset_id],
                    memo: mb_substr(__('harvests.memo', ['number' => $harvest->number, 'item' => $item->name, 'cycle' => $cycle->title]), 0, 250),
                    channel: $channel,
                    rule: 'harvest.v1',
                    userId: $userId,
                );
                $harvest->forceFill(['journal_entry_id' => $journal?->id])->saveQuietly();
            }

            self::startHarvesting($cycle);

            Audit::record('agri.harvest.harvest.created', $harvest,
                summary: __('harvests.saved', ['item' => $item->name, 'qty' => StockQty::text($item, Num::format($qtyBase, 3), $business), 'number' => $harvest->number]),
                meta: ['amount_paisa' => $amount, 'operation_id' => $cycle->id, 'corrects' => $corrects?->number],
                business: $business);

            return $harvest;
        });
    }

    public static function reverse(Harvest $harvest, string $reason, string $channel = Posting::ONLINE, ?string $userId = null): Harvest
    {
        $userId ??= Auth::id();
        $reason = trim($reason);

        return DB::transaction(function () use ($harvest, $reason, $channel, $userId) {
            $harvest = Harvest::withoutGlobalScope('business')->whereKey($harvest->id)->lockForUpdate()->firstOrFail();

            if ($harvest->isReversed()) {
                throw new HarvestException(HarvestException::ALREADY_REVERSED, ['number' => $harvest->number]);
            }

            $cycle = Operation::withoutGlobalScope('business')->findOrFail($harvest->operation_id);

            if ($channel === Posting::ONLINE && self::isClosed($cycle)) {
                throw new HarvestException(HarvestException::CYCLE_CLOSED_REVERSE, ['cycle' => $cycle->title]);
            }

            $business = Business::findOrFail($harvest->business_id);
            $today = now('Asia/Dhaka')->toDateString();

            StockService::reverse($business, $harvest, $today, $reason, channel: $channel, userId: $userId);

            if ($harvest->journal_entry_id && ($entry = JournalEntry::withoutGlobalScope('business')->find($harvest->journal_entry_id))) {
                Posting::reverse($entry, $reason, $channel, $userId);
            }

            $harvest->forceFill([
                'status' => Harvest::REVERSED,
                'reversed_on' => $today,
                'reversal_reason' => $reason,
                'reversed_by' => $userId,
                'reversed_at' => now(),
            ])->save();

            Audit::record('agri.harvest.harvest.reversed', $harvest,
                summary: __('harvests.reversed', ['number' => $harvest->number]),
                meta: ['reason' => $reason, 'amount_paisa' => $harvest->amount_paisa],
                business: $business);

            return $harvest;
        });
    }

    /** "ঠিক করুন": save the corrected entry, then reverse the old one with the reason. */
    public static function correct(Harvest $old, array $data, string $reason, ?string $userId = null): Harvest
    {
        return DB::transaction(function () use ($old, $data, $reason, $userId) {
            $business = Business::findOrFail($old->business_id);
            $data['operation_id'] = $old->operation_id;
            $new = self::create($business, $data, Posting::ONLINE, $userId, $old);
            self::reverse($old, $reason, Posting::ONLINE, $userId);

            return $new;
        });
    }

    /**
     * MSG-M08.01-03: would the cycle's main harvest pass the warning share of
     * the expected yield? Returns [total text, planned text, pct] or null.
     */
    public static function overPlan(Business $business, Operation $cycle, Item $item, int $qtyBase, ?string $exceptId = null): ?array
    {
        $planned = Costing::planned($business, $cycle);

        if (! $planned) {
            return null;
        }

        $total = Costing::harvested($cycle->id, $exceptId) + $qtyBase;
        $pct = intdiv($total * 100, $planned);

        if ($pct < (int) StockSettings::get('over_plan_warning_pct')) {
            return null;
        }

        return [
            'total' => StockQty::text($item, Num::format($total, 3), $business),
            'planned' => StockQty::text($item, Num::format($planned, 3), $business),
            'pct' => Display::number($pct),
        ];
    }

    /** MSG-M08.01-02: landlord's share on a share-cropped (borga) cycle, or null. */
    public static function landlordShare(Business $business, Operation $cycle, Item $item, mixed $qtyBase): ?array
    {
        $pct = $cycle->field('share_pct');

        if (! $cycle->party_id || $pct === null || (float) $pct <= 0) {
            return null;
        }

        $share = Num::mulDiv(Num::parse((string) $qtyBase, Num::QTY), Num::parse((string) $pct, 2), 10000);

        return [
            'party' => $cycle->party?->name,
            'share' => Display::number(rtrim(rtrim((string) $pct, '0'), '.')),
            'qty' => StockQty::text($item, Num::format($share, 3), $business),
        ];
    }

    /** Store the crop was put in last time for this plot (MSG-M08.03-01), or null. */
    public static function lastStoreFor(Operation $cycle): ?StockLocation
    {
        $id = Harvest::withoutGlobalScope('business')->where('business_id', $cycle->business_id)
            ->when($cycle->asset_id, fn ($q) => $q->where('asset_id', $cycle->asset_id), fn ($q) => $q->where('operation_id', $cycle->id))
            ->orderByDesc('harvested_on')->orderByDesc('created_at')->value('stock_location_id');

        $store = $id ? StockLocation::withoutGlobalScope('business')->find($id) : null;

        return $store && ! $store->isArchived() ? $store : null;
    }

    // ------------------------------------------------------------------ steps

    private static function itemFor(Business $business, Operation $cycle, string $role, array $data): Item
    {
        if ($role === Harvest::MAIN) {
            $main = ProduceItems::mainFor($business, $cycle) ?? throw new HarvestException(HarvestException::NO_CROP, ['cycle' => $cycle->title]);

            if (! empty($data['item_id']) && $data['item_id'] !== $main->id) {
                $picked = Item::withoutGlobalScope('business')->where('business_id', $business->id)->findOrFail($data['item_id']);
                if (! ProduceItems::isMainOf($picked, $cycle)) {
                    throw new HarvestException(HarvestException::OTHER_VARIETY, ['item' => $picked->name, 'crop' => $main->name]);
                }
            }

            return $main;
        }

        if (! empty($data['item_id'])) {
            $item = Item::withoutGlobalScope('business')->where('business_id', $business->id)->findOrFail($data['item_id']);

            if (ProduceItems::isMainOf($item, $cycle)) {
                throw new HarvestException(HarvestException::MAIN_AS_BYPRODUCT, ['item' => $item->name]);
            }

            return $item;
        }

        $name = trim((string) ($data['item_name'] ?? ''));

        if ($name === '') {
            throw new HarvestException(HarvestException::ITEM_REQUIRED);
        }

        return ProduceItems::byProduct($business, $name, $cycle);
    }

    private static function storeFor(Business $business, array $data, array &$flags): StockLocation
    {
        if (! empty($data['to_field'])) {
            $had = StockLocation::withoutGlobalScope('business')->where('business_id', $business->id)->where('kind', 'field')->where('status', StockLocation::ACTIVE)->exists();
            $store = Stores::fieldStore($business);
            if (! $had) {
                $flags[] = 'field_store_created';
            }

            return $store;
        }

        $store = ! empty($data['store_id'])
            ? StockLocation::withoutGlobalScope('business')->where('business_id', $business->id)->findOrFail($data['store_id'])
            : Stores::ensureDefault($business);

        if ($store->isArchived()) {
            throw new HarvestException(HarvestException::STORE_ARCHIVED, ['store' => $store->name]);
        }

        return $store;
    }

    /**
     * The first harvest moves the cycle from planned or active to
     * harvesting (FR-M08.01-07). Stand-in: written here on the operations
     * row, checked against the shared status flow when it is there, until
     * the crop cycle module offers a transition call for it.
     */
    private static function startHarvesting(Operation $cycle): void
    {
        if (! in_array($cycle->status, ['planned', 'active'], true)) {
            return;
        }

        if (class_exists(StatusFlow::class)) {
            try {
                $flow = StatusFlow::for('operation', Operation::CROP_CYCLE);
                if ($flow->has('harvesting') && ! $flow->allows($cycle->status, 'harvesting') && ! ($cycle->status === 'planned' && $flow->allows('active', 'harvesting'))) {
                    return;
                }
            } catch (\Throwable) {
                // No flow defined yet: the SRS one (planned → active → harvesting) applies.
            }
        }

        DB::table('operations')->where('id', $cycle->id)->update([
            'status' => 'harvesting',
            'status_changed_at' => now(),
            'version' => DB::raw('version + 1'),
            'updated_at' => now(),
        ]);

        $cycle->status = 'harvesting';
    }
}
