<?php

namespace App\Modules\TailorSms\Support;

use App\Models\Business;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorOrders\Support\OrderMoney;
use App\Modules\TailorSms\Models\TailorMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * M62.03 Whom to tell: orders that are ready now and whose customers have not
 * been told, worked out from the orders as they are at this moment. An order
 * is told once when it is ready, and once more when clothes that came back
 * for a fitting are ready again. The page and the job of the SMS read the
 * same list. Added by hand (batch 37).
 */
final class Waiting
{
    /** @return Collection<int, WaitingItem> */
    public static function of(Business $business, ?int $limit = null): Collection
    {
        $set = ReadySettings::of($business);
        $orders = self::ready($business)->with('party')->withCount(['pieces as here' => fn ($q) => $q->where('step', TailorPiece::DONE), 'pieces as mended' => fn ($q) => $q->where('step', TailorPiece::DONE)->where('back_count', '>', 0)])->orderBy('ready_at')->orderBy('serial')->limit(1000)->get();

        if ($orders->isEmpty()) {
            return collect();
        }

        $told = [];

        foreach (self::rows($business)->whereIn('order_id', $orders->modelKeys())->get(['order_id', 'kind', 'state']) as $row) {
            $told[$row->order_id][$row->kind] = $row->state;
        }

        $list = $orders->map(fn (TailorOrder $o) => [$o, self::kindOf($o)])->filter(fn ($p) => $p[0]->here > 0 && in_array($told[$p[0]->getKey()][$p[1]] ?? null, [null, TailorMessage::FAILED], true))->values();
        $list = $limit === null ? $list : $list->take($limit);
        $due = OrderMoney::figuresOf($business, $list->map(fn ($p) => $p[0]));
        $agreed = Consents::among($business, $list->map(fn ($p) => $p[0]->party_id)->filter()->unique()->values()->all());

        return $list->map(function ($p) use ($told, $due, $agreed, $set) {
            [$order, $kind] = $p;
            $item = new WaitingItem($order, $kind, self::days($order), (int) $order->here, $due[(string) $order->getKey()]['due'] ?? 0);
            $item->noSms = match (true) {
                (int) $set['sms'] !== 1 => 'off',
                $item->mobile() === null => 'no_mobile',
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
        $order = self::ready($business)->whereKey($item->order->getKey())->withCount(['pieces as mended' => fn ($q) => $q->where('step', TailorPiece::DONE)->where('back_count', '>', 0)])->first();

        return $order !== null && self::kindOf($order) === $item->kind;
    }

    /** @return Builder<TailorMessage> */
    public static function rows(Business $business): Builder
    {
        return TailorMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    private static function ready(Business $business): Builder
    {
        return TailorOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', TailorOrder::READY)->whereNotNull('ready_at')
            ->where('ready_at', '>', now()->subDays((int) ReadySettings::get('late_days')));
    }

    private static function kindOf(TailorOrder $order): string
    {
        return $order->mended > 0 ? TailorMessage::FITTING : TailorMessage::READY;
    }

    private static function days(TailorOrder $order): int
    {
        return max(0, (int) $order->ready_at->setTimezone('Asia/Dhaka')->startOfDay()->diffInDays(ReadySettings::now()->startOfDay()));
    }
}
