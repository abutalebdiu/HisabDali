<?php

namespace App\Modules\Cod\Support;

use App\Models\User;
use App\Modules\Cod\Models\CodBlock;
use App\Modules\Ledger\Support\Money;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Settings\ShopRules;
use App\Modules\ShopOrders\Support\CheckoutException;
use App\Support\BanglaInput;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M18.10 The risk of goods sent and paid at the door. The admin's limits
 * (/admin/settings/shop) hold for what is delivered; goods the buyer fetches
 * have none, because nobody travels for nothing:
 *
 *  - one order costs at most cod_max; without signing in at most
 *    cod_guest_max, because an account's number was checked by a code;
 *  - a number that did not take cod_refused parcels in cod_refused_days, of
 *    at least two sellers and at least as many as it did take, can only
 *    fetch goods. Two sellers, so that one seller alone cannot stop a buyer;
 *  - the admin can stop a number or let one through (cod_blocks).
 *
 * Only what came back by the buyer's doing counts (came_back_kind buyer or
 * away). Added by hand (batch 14).
 */
final class CodRisk
{
    /**
     * May this order be sent and paid at the door?
     *
     * @param  int  $doorPaisa  what the parts that are delivered cost together, charge included
     *
     * @throws CheckoutException cod_blocked, cod_guest, cod_max
     */
    public static function check(string $mobile, ?User $user, int $doorPaisa): void
    {
        if ($doorPaisa < 1) {
            return;
        }

        foreach (array_unique(array_filter([$mobile, (string) BanglaInput::mobile((string) $user?->mobile)])) as $number) {
            if (self::isStopped($number)) {
                throw new CheckoutException('cod_blocked');
            }
        }

        $max = (int) ShopRules::get('cod_max') * 100;
        $guest = (int) ShopRules::get('cod_guest_max') * 100;

        if ($max > 0 && $doorPaisa > $max) {
            throw new CheckoutException('cod_max', ['max' => Money::show($max)]);
        }

        if ($user === null && $guest > 0 && $doorPaisa > $guest) {
            throw new CheckoutException('cod_guest', ['max' => Money::show($guest)]);
        }
    }

    public static function isStopped(string $mobile): bool
    {
        $kind = CodBlock::query()->where('mobile', $mobile)->running()->value('kind');

        return $kind === null ? self::counted()->where('buyer_mobile', $mobile)->exists() : $kind === CodBlock::BLOCK;
    }

    /**
     * What a number did with its orders in the days that count, at every
     * seller; never which seller. Null when there is nothing to tell.
     *
     * @return array{taken: int, refused: int, away: int, stopped: bool, days: int}|null
     */
    public static function history(string $mobile): ?array
    {
        $days = (int) ShopRules::get('cod_refused_days');
        $row = self::closed()->where('buyer_mobile', $mobile)->selectRaw(self::COUNTS)->first();

        if ($row === null || (int) $row->taken + (int) $row->refused + (int) $row->away === 0) {
            return null;
        }

        return ['taken' => (int) $row->taken, 'refused' => (int) $row->refused, 'away' => (int) $row->away, 'stopped' => self::isStopped($mobile), 'days' => $days];
    }

    /** Numbers stopped by the count alone, for the admin. @return Collection<int, object> buyer_mobile, taken, refused, away, last */
    public static function stopped(int $limit = 100): Collection
    {
        return self::counted()->whereNotIn('buyer_mobile', CodBlock::query()->running()->select('mobile'))
            ->selectRaw('max(closed_at) as last, '.self::COUNTS)->orderByRaw('max(closed_at) desc')->limit($limit)->get();
    }

    private const COUNTS = "count(*) filter (where state in ('delivered', 'picked_up')) as taken, count(*) filter (where state = 'came_back' and came_back_kind = 'buyer') as refused, count(*) filter (where state = 'came_back' and came_back_kind = 'away') as away";

    /** Orders of the days that count that ended with or without a sale. */
    private static function closed(): Builder
    {
        return DB::table('seller_orders')->where('closed_at', '>=', Carbon::now()->subDays((int) ShopRules::get('cod_refused_days')))
            ->whereIn('state', [...SellerOrder::SOLD, SellerOrder::CAME_BACK]);
    }

    /** The numbers over the admin's count, one row each. */
    private static function counted(): Builder
    {
        $limit = (int) ShopRules::get('cod_refused');
        $bad = "state = 'came_back' and came_back_kind in ('buyer', 'away')";

        return self::closed()->select('buyer_mobile')->when($limit < 1, fn (Builder $q) => $q->whereRaw('false'))->groupBy('buyer_mobile')
            ->havingRaw("count(*) filter (where {$bad}) >= ?", [max(1, $limit)])
            ->havingRaw("count(distinct business_id) filter (where {$bad}) >= 2")
            ->havingRaw("count(*) filter (where {$bad}) >= count(*) filter (where state in ('delivered', 'picked_up'))");
    }
}
