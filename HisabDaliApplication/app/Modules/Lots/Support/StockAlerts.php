<?php

namespace App\Modules\Lots\Support;

use App\Models\Business;
use App\Modules\ExpiryWatch\Support\AlertDays;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Models\StockAlert;
use App\Modules\ModuleRegistry\Support\BusinessModules;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * NTF-21 (lot expiring or expired, FR-M09.03-16) and NTF-22 (low stock,
 * FR-M09.04-04, -05). Added by hand (batch 7).
 *
 * run() is the daily stock check (07:00 Asia/Dhaka, routes/console.php):
 * for every business it raises one alert per lot with stock whose expiry
 * date falls from today to today + expiry_alert_days (0 = off), one per
 * lot with stock whose expiry date has passed, and works out the low state
 * of every item with a level (expired lots stop counting as usable without
 * any movement).
 *
 * raise() writes a stock_alerts row with a dedupe key ({lot}:{expiry}:{kind}
 * or {item}:{low_since}), so a rerun raises nothing twice, and, after the
 * transaction commits, hands the alert to
 * App\Modules\Notifications\Support\Notify::send() when that module is there
 * (built by another agent in the same batch). Until then the alerts show on
 * the alerts page (/panel/lots/alerts) and the dashboard card only.
 * A feed shop (M60.04, batch 37) has days of its own by kind of good and for
 * one good, a second word shortly before the end, and one notice when many
 * come on one day: runFor() asks ExpiryWatch\Support\AlertDays, which is null
 * for every other business.
 * Types and audience come from the Notifications catalogue: NTF-21
 * stock.lot_expiring / stock.lot_expired, NTF-22 stock.low, sent to the
 * holders of core.inventory.stock.adjust (stand-in for the SRS key
 * core.inventory.movement.create) and the owner.
 */
final class StockAlerts
{
    public const NOTIFY = '\\App\\Modules\\Notifications\\Support\\Notify';

    /** @return array{businesses: int, expiring: int, expired: int, low: int} */
    public static function run(?string $today = null): array
    {
        $today ??= CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $counts = ['businesses' => 0, 'expiring' => 0, 'expired' => 0, 'low' => 0];

        $ids = DB::table('lots')->where('qty_balance', '>', 0)->whereNotNull('expires_on')->distinct()->pluck('business_id')
            ->merge(DB::table('items')->whereNotNull('low_stock_qty')->where('track_stock', true)->distinct()->pluck('business_id'))
            ->unique()->values()->all();

        foreach (array_chunk($ids, 200) as $chunk) {
            foreach (Business::query()->whereIn('id', $chunk)->get() as $business) {
                if (BusinessModules::closed($business, 'M09')) {
                    continue; // stock is switched off here (batch 49, M31.03)
                }

                try {
                    $one = self::runFor($business, $today);
                } catch (\Throwable $e) {
                    Log::error('lots.alerts.failed', ['business_id' => $business->id, 'error' => $e->getMessage()]);

                    continue;
                }

                $counts['businesses']++;
                foreach (['expiring', 'expired', 'low'] as $k) {
                    $counts[$k] += $one[$k];
                }
            }
        }

        Log::info('lots.alerts', $counts + ['day' => $today]);

        return $counts;
    }

    /** @return array{expiring: int, expired: int, low: int} */
    public static function runFor(Business $business, ?string $today = null): array
    {
        $today ??= CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $days = LotSettings::expiryAlertDays($business);
        $out = ['expiring' => 0, 'expired' => 0, 'low' => 0];

        $own = AlertDays::for($business);
        $most = $own === null ? $days : $own->most($days);

        if ($most > 0) {
            $until = CarbonImmutable::parse($today)->addDays($most)->toDateString();
            $lots = Lot::withoutGlobalScope('business')->where('business_id', $business->getKey())
                ->where('status', Lot::OPEN)->where('qty_balance', '>', 0)->whereNotNull('expires_on')
                ->where('expires_on', '<=', $until)
                ->whereIn('item_id', Item::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('track_expiry', true)->select('id'))
                ->with('item')->get();

            foreach ($lots as $lot) {
                $step = $own === null ? 'expiring' : $own->step($lot, $days, $today);

                if ($step === null) {
                    continue; // Its own days have not come yet.
                }

                $expiry = $lot->expires_on->format('Y-m-d');
                $kind = $expiry < $today ? 'lot_expired' : 'lot_expiring';
                $key = $lot->id.':'.$expiry.':'.($kind === 'lot_expired' ? 'expired' : $step);
                $data = [
                    'lot_no' => $lot->lot_no,
                    'expires_on' => $expiry,
                    'days' => $lot->daysLeft($today),
                    'qty' => (string) $lot->qty_balance,
                ];

                if (self::raise($business, $kind, $lot->item, $lot, $key, $data, $own === null ? null : $own->hold(...))) {
                    $out[$kind === 'lot_expired' ? 'expired' : 'expiring']++;
                }
            }

            $own?->tell();
        }

        $itemIds = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Item::ACTIVE)->where('track_stock', true)->whereNotNull('low_stock_qty')->pluck('id')->all();

        $out['low'] = count(DB::transaction(fn () => LowStock::recompute($business, $itemIds, true, $today)));

        return $out;
    }

    /**
     * Raise one alert unless its dedupe key is already there. Returns
     * whether it is new. The notice goes out after the commit; $then takes
     * the alert instead, for who tells several at once (batch 37).
     */
    public static function raise(Business $business, string $kind, Item $item, ?Lot $lot, string $dedupeKey, array $data, ?callable $then = null): bool
    {
        $id = (string) Str::uuid();
        $inserted = DB::table('stock_alerts')->insertOrIgnore([
            'id' => $id,
            'business_id' => $business->getKey(),
            'kind' => $kind,
            'item_id' => $item->id,
            'lot_id' => $lot?->id,
            'dedupe_key' => mb_substr($dedupeKey, 0, 160),
            'data' => json_encode($data + ['item' => $item->name], JSON_UNESCAPED_UNICODE),
            'notified' => false,
            'created_at' => now(),
        ]);

        if ($inserted === 0) {
            return false;
        }

        DB::afterCommit(fn () => $then === null ? self::send($business, $id) : $then($id));

        return true;
    }

    /** Hand one alert to the notifications module, when it exists. */
    public static function send(Business $business, string $alertId): void
    {
        $notify = self::NOTIFY;

        if (! class_exists($notify)) {
            return;
        }

        $alert = StockAlert::withoutGlobalScope('business')->with(['item.baseUnit', 'item.packUnit', 'lot'])->find($alertId);

        if (! $alert || ! $alert->item) {
            return;
        }

        $type = (string) (((array) LotSettings::get('notify_types'))[$alert->kind] ?? 'stock.'.$alert->kind);
        $url = $alert->kind === 'low_stock'
            ? (\Illuminate\Support\Facades\Route::has('panel.lots.alerts') ? route('panel.lots.alerts', [], false) : null)
            : ($alert->lot && \Illuminate\Support\Facades\Route::has('panel.lots.show') ? route('panel.lots.show', $alert->lot, false) : null);

        try {
            // Audience null: Notify sends to the holders of the type's permission (core.inventory.stock.adjust) and the owner.
            $notify::send($business, null, $type, [
                'title' => ['bn' => __('lots.alerts.kinds.'.$alert->kind, [], 'bn'), 'en' => __('lots.alerts.kinds.'.$alert->kind, [], 'en')],
                'body' => ['bn' => self::text($business, $alert, 'bn'), 'en' => self::text($business, $alert, 'en')],
                'item' => (string) $alert->item->name,
                'lot' => (string) ($alert->lot?->lot_no ?? ''),
                '_dedupe' => mb_substr((string) $alert->dedupe_key, 0, 80),
                '_subject_type' => $alert->lot ? 'lot' : 'item',
                '_subject_id' => (string) ($alert->lot_id ?? $alert->item_id),
            ], $url);

            DB::table('stock_alerts')->where('id', $alert->id)->update(['notified' => true]);
        } catch (\Throwable $e) {
            Log::warning('lots.alerts.notify_failed', ['alert_id' => $alert->id, 'error' => $e->getMessage()]);
        }
    }

    /** One alert as words: "CB-2508 · কার্বেন্ডাজিম: ২৮ দিন পর মেয়াদ শেষ". */
    public static function text(Business $business, StockAlert $alert, ?string $locale = null): string
    {
        $d = (array) $alert->data;
        $item = $alert->item;

        if ($alert->kind === 'low_stock') {
            return __('lots.alerts.low_text', [
                'item' => $item?->name ?? ($d['item'] ?? ''),
                'qty' => $item ? StockQty::text($item, $d['usable'] ?? '0', $business) : '',
                'limit' => $item ? StockQty::text($item, $d['level'] ?? '0', $business) : '',
            ], $locale);
        }

        $line = $alert->kind === 'lot_expired'
            ? __('lots.chips.expired', [], $locale)
            : __('lots.chips.expiring', ['days' => Display::number((int) ($d['days'] ?? 0))], $locale);

        return __('lots.alerts.lot_text', [
            'lot' => $d['lot_no'] ?? '',
            'item' => $item?->name ?? ($d['item'] ?? ''),
            'qty' => $item ? StockQty::text($item, $d['qty'] ?? '0', $business) : '',
            'line' => $line,
        ], $locale);
    }
}
