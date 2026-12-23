<?php

namespace App\Modules\LaundrySms\Support;

use App\Models\Business;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundrySms\Models\LaundryMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * M43.06 "আজ কাকে জানাবেন": orders that are ready now and whose customers
 * have not been told, worked out from the orders as they are at this moment.
 * One thing at a time for an order: ready, then (after so many days) still
 * not collected, then once more; never more. The page and the job of the SMS
 * read the same list. Added by hand (batch 27).
 */
final class Waiting
{
    /** @return Collection<int, WaitingItem> */
    public static function of(Business $business, ?int $limit = null): Collection
    {
        $set = ReadySettings::of($business);
        $orders = self::ready($business)->with('party')->withCount(['pieces as here' => fn ($q) => $q->where('state', LaundryPiece::DONE)])->orderBy('ready_at')->orderBy('serial')->limit(1000)->get();

        if ($orders->isEmpty()) {
            return collect();
        }

        $told = $heard = [];
        $gap = ReadySettings::now()->subDays((int) ReadySettings::get('gap_days'))->toDateString();

        foreach (self::rows($business)->whereIn('order_id', $orders->modelKeys())->get(['order_id', 'kind', 'state', 'day']) as $row) {
            $told[$row->order_id][$row->kind] = $row->state;
            $row->state !== LaundryMessage::FAILED && $row->day->toDateString() > $gap && $heard[$row->order_id] = true;
        }

        $list = $orders->map(fn (LaundryOrder $o) => [$o, self::kindOf($o, $set)])
            ->filter(fn ($p) => $p[0]->here > 0 && ! isset($heard[$p[0]->getKey()]) && in_array($told[$p[0]->getKey()][$p[1]] ?? null, [null, LaundryMessage::FAILED], true))
            // Clothes that are ready today first, then those that wait longest.
            ->sortBy(fn ($p) => $p[1] === LaundryMessage::READY ? 0 : 1)->values();
        $list = $limit === null ? $list : $list->take($limit);
        $due = Bills::figuresOf($business, $list->map(fn ($p) => $p[0]));
        $agreed = Consents::among($business, $list->map(fn ($p) => $p[0]->party_id)->filter()->unique()->values()->all());

        return $list->map(function ($p) use ($told, $due, $agreed, $set) {
            [$order, $kind] = $p;
            $item = new WaitingItem($order, $kind, self::days($order), (int) $order->here, $due[(string) $order->getKey()]['due'] ?? 0);
            $item->noSms = match (true) {
                (int) $set['sms'] !== 1 => 'off',
                $item->mobile() === null => 'no_mobile',
                $order->party === null => 'nobody',
                (bool) $order->party->sms_opt_out => 'opted_out',
                ! ($agreed[(string) $order->party_id] ?? false) => 'not_agreed',
                isset($told[$order->getKey()][$kind]) => 'failed',
                default => null,
            };

            return $item;
        });
    }

    /** The order is still ready and it is still this that has to be said: asked again right before the customer is told. */
    public static function stands(WaitingItem $item, Business $business): bool
    {
        $order = self::ready($business)->whereKey($item->order->getKey())->first();

        return $order !== null && self::kindOf($order, ReadySettings::of($business)) === $item->kind;
    }

    /** @return Builder<LaundryMessage> */
    public static function rows(Business $business): Builder
    {
        return LaundryMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    private static function ready(Business $business): Builder
    {
        return LaundryOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', LaundryOrder::READY)->whereNotNull('ready_at')
            ->where('ready_at', '>', now()->subDays((int) ReadySettings::get('late_days')));
    }

    /** @param array<string, mixed> $set */
    private static function kindOf(LaundryOrder $order, array $set): string
    {
        $days = self::days($order);

        return match (true) {
            $set['second_days'] > 0 && $days >= $set['second_days'] => LaundryMessage::SECOND,
            $set['first_days'] > 0 && $days >= $set['first_days'] => LaundryMessage::FIRST,
            default => LaundryMessage::READY,
        };
    }

    private static function days(LaundryOrder $order): int
    {
        return max(0, (int) $order->ready_at->setTimezone('Asia/Dhaka')->startOfDay()->diffInDays(ReadySettings::now()->startOfDay()));
    }
}
