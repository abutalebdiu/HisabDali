<?php

namespace App\Modules\ExpiryWatch\Support;

use App\Models\Business;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Support\StockAlerts;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M60.04 When a feed shop hears of a lot, asked by Lots\Support\StockAlerts:
 * the days of the good itself, else of its kind (WatchSettings), else the
 * setting of the business; once more shortly before the end; and once when
 * the day has passed. What is new on one day is told in one notice. Added by
 * hand (batch 37).
 */
final class AlertDays
{
    /** @var list<string> new alerts of this run */
    private array $new = [];

    /** @param array<string, int> $days item id => days, for the goods of the list */
    private function __construct(private readonly Business $business, private readonly array $days, private readonly int $again) {}

    /** Null when the business is no feed shop or vet clinic (M78, batch 45) or has no goods on its list: then nothing is different. */
    public static function for(Business $business): ?self
    {
        if (! ModuleSwitch::on($business, 'commerce.feed_shop')) {
            return null;
        }

        $set = WatchSettings::of($business);
        $days = DB::table('feed_goods')->where('business_id', $business->getKey())->whereIn('kind', FeedGood::EXPIRES)->get(['item_id', 'kind', 'expiry_days'])
            ->mapWithKeys(fn ($g) => [(string) $g->item_id => (int) ($g->expiry_days ?? $set['days'][$g->kind])])->all();

        return $days === [] ? null : new self($business, $days, $set['again_days']);
    }

    /** How far ahead has to be looked at all. $common is the setting of the business. */
    public function most(int $common): int
    {
        return max([$common, ...array_values($this->days)]);
    }

    /** expiring, expiring_again or expired; null when it is too early, or this good is not watched (0 days). */
    public function step(Lot $lot, int $common, string $today): ?string
    {
        $days = $this->days[(string) $lot->item_id] ?? $common;
        $left = (int) $lot->daysLeft($today);

        return match (true) {
            $days <= 0 || $left > $days => null,
            $left < 0 => 'expired',
            $left <= $this->again && isset($this->days[(string) $lot->item_id]) => 'expiring_again',
            default => 'expiring',
        };
    }

    public function hold(string $alertId): void
    {
        $this->new[] = $alertId;
    }

    /** One: the usual notice of that lot. Several: one notice for all, with the way to the list. */
    public function tell(): void
    {
        $ids = $this->new;
        $this->new = [];

        if (count($ids) < 2) {
            array_map(fn (string $id) => StockAlerts::send($this->business, $id), $ids);

            return;
        }

        try {
            $over = DB::table('stock_alerts')->whereIn('id', $ids)->where('kind', 'lot_expired')->count();
            $body = fn (string $locale) => implode(' ', array_filter([
                count($ids) > $over ? (string) __('expiry_watch.notice.soon', ['n' => self::number(count($ids) - $over, $locale)], $locale) : null,
                $over > 0 ? (string) __('expiry_watch.notice.over', ['n' => self::number($over, $locale)], $locale) : null,
            ]));
            Notify::send($this->business, null, SaleStops::NOTICE, [
                'title' => ['bn' => __('expiry_watch.notice.title', [], 'bn'), 'en' => __('expiry_watch.notice.title', [], 'en')],
                'body' => ['bn' => $body('bn'), 'en' => $body('en')], '_dedupe' => 'day:'.$ids[0],
            ], route('panel.expiry_watch.index', count($ids) === $over ? ['tab' => 'over'] : [], false));
            DB::table('stock_alerts')->whereIn('id', $ids)->update(['notified' => true]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function number(int $n, string $locale): string
    {
        $now = app()->getLocale();
        app()->setLocale($locale);

        try {
            return Display::number($n);
        } finally {
            app()->setLocale($now);
        }
    }
}
