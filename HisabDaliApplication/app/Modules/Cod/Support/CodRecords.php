<?php

namespace App\Modules\Cod\Support;

use App\Models\Business;
use App\Modules\Cod\Models\CodMove;
use App\Modules\Cod\Models\CodRecord;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Support\Collection;

/**
 * M18.01 Who has the money of an order paid at the door. SellerOrders calls
 * it inside the step's own transaction, with the order's row locked:
 *
 *     handOver ─▶ waiting ─delivered─▶ received            (paid into an account at once)
 *                    │               └▶ carried ─paid─▶ received   (the courier or the seller's man has it)
 *                    │               └▶ owed    ─paid─▶ received   (the buyer pays later)
 *                    └─cameBack─▶ nothing
 *
 * It follows the books, it is not one: the sale, the dues and the cash
 * account are written by the sale itself. The platform holds no money.
 * Added by hand (batch 14).
 */
final class CodRecords
{
    /** The goods left: the buyer will pay this much. */
    public static function sent(SellerOrder $order, ?string $userId): void
    {
        self::to($order, CodRecord::WAITING, $userId);
    }

    /** The buyer has the goods, the money is not with the seller yet. @param string|null $holder carrier or buyer */
    public static function collected(SellerOrder $order, ?string $holder, ?string $userId): void
    {
        self::to($order, $holder === 'buyer' ? CodRecord::OWED : CodRecord::CARRIED, $userId);
    }

    /** It is in one of the seller's accounts. @param int|null $paisa another sum than the order's total: goods came back before it was paid */
    public static function received(SellerOrder $order, string $accountId, ?string $userId, ?int $paisa = null): void
    {
        self::to($order, CodRecord::RECEIVED, $userId, $accountId, $paisa ?? (int) $order->total_paisa);
    }

    /** The goods came back unsold. */
    public static function nothing(SellerOrder $order, ?string $userId): void
    {
        self::to($order, CodRecord::NOTHING, $userId);
    }

    public static function of(SellerOrder $order): ?CodRecord
    {
        return CodRecord::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->with(['moves.user', 'moves.account'])->first();
    }

    /**
     * Money not with the seller yet, by who has it; the largest sum first.
     *
     * @return array{carried: Collection, owed: array{n: int, paisa: int}, waiting: array{n: int, paisa: int}}
     *                                                                                                         carried: list of name, mobile, n, paisa, since
     */
    public static function summary(Business $business): array
    {
        $rows = CodRecord::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('state', CodRecord::OUT)->with('order')->get();
        $left = fn (CodRecord $r) => $r->state === CodRecord::WAITING || $r->order === null ? $r->amount_paisa : SellerOrders::leftToPay($business, $r->order);
        $sum = fn (string $state) => ['n' => $rows->where('state', $state)->count(), 'paisa' => $rows->where('state', $state)->sum($left)];

        return [
            'carried' => $rows->where('state', CodRecord::CARRIED)->groupBy(fn (CodRecord $r) => mb_strtolower(trim($r->holderText())))->map(fn (Collection $g) => [
                'name' => $g->first()->holderText(), 'mobile' => $g->pluck('holder_mobile')->filter()->first(), 'n' => $g->count(), 'paisa' => $g->sum($left), 'since' => $g->min('since'),
            ])->sortByDesc('paisa')->values(),
            'owed' => $sum(CodRecord::OWED),
            'waiting' => $sum(CodRecord::WAITING),
        ];
    }

    // -------------------------------------------------------------- inside

    private static function to(SellerOrder $order, string $state, ?string $userId, ?string $accountId = null, ?int $received = null): void
    {
        $record = CodRecord::query()->withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->lockForUpdate()->first() ?? new CodRecord;
        $from = $record->exists ? $record->state : null;
        $record->forceFill([
            'business_id' => $order->business_id,
            'seller_order_id' => $order->getKey(),
            'state' => $state,
            'carrier_kind' => $order->carrier_kind,
            'holder_name' => $order->carrier_name,
            'holder_mobile' => $order->carrier_mobile,
            'amount_paisa' => (int) $order->total_paisa,
            'received_paisa' => $received ?? 0,
            'since' => now(),
        ])->save();

        (new CodMove)->forceFill([
            'cod_record_id' => $record->getKey(), 'from_state' => $from, 'to_state' => $state, 'amount_paisa' => $received ?? (int) $order->total_paisa,
            'account_id' => $accountId, 'user_id' => $userId, 'created_at' => now(),
        ])->save();
    }
}
