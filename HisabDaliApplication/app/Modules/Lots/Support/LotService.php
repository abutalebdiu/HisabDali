<?php

namespace App\Modules\Lots\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\Lot;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * M09.03 / M08.02 What a person may change on a lot, and the lot switches
 * of an item. Added by hand (batch 7). Quantities never change here: they
 * move only through StockService.
 */
final class LotService
{
    /**
     * FR-M09.03-15: expiry date, made-on date and note, with the version
     * check (FR-ID-05). Returns the changed fields (empty: nothing sent, no
     * new version).
     *
     * @param  array{expires_on?: ?string, made_on?: ?string, notes?: ?string}  $data
     */
    public static function update(Lot $lot, array $data, int $version, ?string $userId = null): array
    {
        return DB::transaction(function () use ($lot, $data, $version, $userId) {
            $lot = Lot::withoutGlobalScope('business')->whereKey($lot->id)->lockForUpdate()->firstOrFail();

            if ((int) $lot->version !== $version) {
                throw new LotException(LotException::VERSION_CONFLICT);
            }

            $item = Item::withoutGlobalScope('business')->findOrFail($lot->item_id);
            $expires = array_key_exists('expires_on', $data) ? (blank($data['expires_on']) ? null : (string) $data['expires_on']) : $lot->expires_on?->format('Y-m-d');
            $made = array_key_exists('made_on', $data) ? (blank($data['made_on']) ? null : (string) $data['made_on']) : $lot->made_on?->format('Y-m-d');
            $notes = array_key_exists('notes', $data) ? (blank($data['notes']) ? null : trim((string) $data['notes'])) : $lot->notes;

            if ($expires === null && LotTracker::tracksExpiry($item)) {
                throw new LotException(LotException::EXPIRY_REQUIRED);
            }

            LotTracker::checkDates($lot->lot_date->format('Y-m-d'), $expires, $made);

            $before = ['expires_on' => $lot->expires_on?->format('Y-m-d'), 'made_on' => $lot->made_on?->format('Y-m-d'), 'notes' => $lot->notes];
            $after = ['expires_on' => $expires, 'made_on' => $made, 'notes' => $notes];
            $changes = array_filter($after, fn ($v, $k) => $before[$k] !== $v, ARRAY_FILTER_USE_BOTH);

            if ($changes === []) {
                return [];
            }

            $meta = (array) $lot->meta;
            if ($expires !== null) {
                unset($meta['expiry_missing']);
            }

            $lot->forceFill($after + ['meta' => $meta, 'version' => $lot->version + 1])->save();

            Audit::record('core.inventory.lot.updated', $lot,
                summary: __('lots.audit.updated', ['lot' => $lot->lot_no], 'bn'),
                changes: array_map(fn ($k) => [$before[$k], $after[$k]], array_combine(array_keys($changes), array_keys($changes))),
                business: (string) $lot->business_id);

            return $changes;
        });
    }

    /**
     * FR-M08.02-09: grade and moisture of a harvest lot (MSG-M08.02-07 for
     * other lots), with the version check; nothing is posted.
     */
    public static function updateGrade(Lot $lot, ?string $grade, ?string $moisture, int $version): array
    {
        return DB::transaction(function () use ($lot, $grade, $moisture, $version) {
            $lot = Lot::withoutGlobalScope('business')->whereKey($lot->id)->lockForUpdate()->firstOrFail();

            if (! $lot->isHarvestLot()) {
                throw new LotException(LotException::NOT_HARVEST_LOT);
            }

            if ((int) $lot->version !== $version) {
                throw new LotException(LotException::VERSION_CONFLICT);
            }

            $attrs = (array) $lot->getAttribute('attributes');
            $before = ['grade' => $attrs['grade'] ?? null, 'moisture_pct' => isset($attrs['moisture_pct']) ? (string) $attrs['moisture_pct'] : null];
            $after = ['grade' => blank($grade) ? null : $grade, 'moisture_pct' => blank($moisture) ? null : (string) $moisture];
            $changes = array_filter($after, fn ($v, $k) => $before[$k] !== $v, ARRAY_FILTER_USE_BOTH);

            if ($changes === []) {
                return [];
            }

            $lot->forceFill([
                'attributes' => array_filter(array_merge($attrs, $after), fn ($v) => $v !== null),
                'version' => $lot->version + 1,
            ])->save();

            Audit::record('agri.harvest.lot.updated', $lot,
                summary: __('lots.harvest.updated', ['lot_no' => $lot->lot_no], 'bn'),
                changes: array_map(fn ($k) => [$before[$k], $after[$k]], array_combine(array_keys($changes), array_keys($changes))),
                business: (string) $lot->business_id);

            return $changes;
        });
    }

    /**
     * FR-M09.03-01, -02: the lot switches of an item. track_lots needs
     * track_stock; it may be switched off only while every lot of the item
     * is at zero (MSG-M09.03-07). track_expiry needs track_lots.
     * Returns 'tracking_started' when lots were switched on with stock in hand (MSG-M09.03-16).
     */
    public static function setTracking(Business $business, Item $item, bool $lots, bool $expiry, ?string $userId = null): ?string
    {
        return DB::transaction(function () use ($business, $item, $lots, $expiry, $userId) {
            $item = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $was = LotTracker::tracks($item);
            $userId ??= Auth::id();

            if ($lots && (! $item->track_stock || $item->item_type === 'service')) {
                throw new LotException(LotException::NEEDS_TRACK_STOCK);
            }

            if ($expiry && ! $lots) {
                throw new LotException(LotException::NEEDS_TRACK_LOTS);
            }

            if ($was && ! $lots) {
                $holding = Lot::withoutGlobalScope('business')->where('item_id', $item->id)->where('qty_balance', '!=', 0)->count();
                if ($holding > 0) {
                    throw new LotException(LotException::TRACK_OFF_BLOCKED, ['n' => \App\Support\Display::number($holding)]);
                }
            }

            $before = ['track_lots' => $item->getAttribute('track_lots'), 'track_expiry' => (bool) $item->getAttribute('track_expiry')];
            DB::table('items')->where('id', $item->id)->update(['track_lots' => $lots, 'track_expiry' => $expiry, 'updated_at' => now()]);

            Audit::record('core.master.item.updated', $item,
                summary: __('lots.audit.tracking', ['item' => $item->name], 'bn'),
                changes: ['track_lots' => [$before['track_lots'], $lots], 'track_expiry' => [$before['track_expiry'], $expiry]],
                business: $business);

            // Expired lots stop counting as usable when expiry is switched on or off (FR-M09.04-02).
            LowStock::recompute($business, [$item->id], false);

            return ! $was && $lots && (float) $item->stockQty() > 0 ? 'tracking_started' : null;
        });
    }
}
