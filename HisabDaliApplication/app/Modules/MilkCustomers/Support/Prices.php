<?php

namespace App\Modules\MilkCustomers\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\MilkCustomers\Models\MilkCustomer;
use App\Modules\MilkCustomers\Models\MilkPrice;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M58.05 What a litre costs on a day, and the only writer of milk_prices.
 *
 * The price of milk that was given is found by its day, in this order: the
 * price of the bill it is on, a price typed for it alone, the last price of
 * the customer that began by that day, the last usual price of the farm that
 * began by that day. So a new price never touches the days before it, and
 * milk on a bill keeps the price of the bill whatever is changed later.
 * LITRE says it in SQL, the one place for all sums. Added by hand (batch 36).
 */
final class Prices
{
    /** Price of a litre of a row "d" of milk_deliveries, in paisa; null: no price is known for that day. */
    public const LITRE = '(coalesce(d.billed_price_paisa, d.price_paisa, '
        .'(select p.price_paisa from milk_prices p where p.milk_customer_id = d.milk_customer_id and p.from_on <= d.day order by p.from_on desc limit 1), '
        .'(select p.price_paisa from milk_prices p where p.business_id = d.business_id and p.milk_customer_id is null and p.from_on <= d.day order by p.from_on desc limit 1)))';

    /** What a row "d" costs: litres x price, whole paisa, each row by itself, so that every sum is the sum of what is shown. */
    public const PAISA = 'round(d.qty * '.self::LITRE.')::bigint';

    /**
     * Price of a day for each of these customers.
     *
     * @param  Collection<int, MilkCustomer>  $customers
     * @return array<string, array{paisa: ?int, own: bool}> by customer id
     */
    public static function on(Business $b, Collection $customers, string $day): array
    {
        $rows = MilkPrice::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('from_on', '<=', $day)->orderBy('from_on')->get();
        $last = $rows->keyBy(fn (MilkPrice $p) => (string) $p->milk_customer_id);
        $usual = $last->get('')?->price_paisa;

        return $customers->mapWithKeys(function (MilkCustomer $c) use ($last, $usual) {
            $own = $last->get((string) $c->getKey())?->price_paisa;

            return [(string) $c->getKey() => ['paisa' => $own ?? $usual, 'own' => $own !== null]];
        })->all();
    }

    /** All prices of a customer, or of the farm (null), the newest day first. @return Collection<int, MilkPrice> */
    public static function of(Business $b, ?MilkCustomer $customer): Collection
    {
        return MilkPrice::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())
            ->when($customer !== null, fn ($q) => $q->where('milk_customer_id', $customer->getKey()), fn ($q) => $q->whereNull('milk_customer_id'))->orderByDesc('from_on')->get();
    }

    /**
     * From this day on a litre costs so much. The same day again puts it
     * right. Null (only for a customer): the usual price again.
     */
    public static function set(Business $b, ?MilkCustomer $customer, ?int $paisa, string $from, ?string $userId): MilkPrice
    {
        if ($customer === null && $paisa === null) {
            throw new MilkException('price', [], 'price');
        }

        return DB::transaction(function () use ($b, $customer, $paisa, $from, $userId) {
            // The business first, as a round and a bill do: nobody makes a bill while a price moves.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $row = self::of($b, $customer)->first(fn (MilkPrice $p) => $p->from_on->toDateString() === $from) ?? new MilkPrice;
            $row->forceFill(['business_id' => $b->getKey(), 'milk_customer_id' => $customer?->getKey(), 'price_paisa' => $paisa, 'from_on' => $from] + ($row->exists ? [] : ['created_by' => $userId]))->save();
            self::said('set', $b, $customer, $row);

            return $row;
        });
    }

    /** A price that was written wrongly goes; the one before it counts again. */
    public static function drop(Business $b, MilkPrice $price): void
    {
        DB::transaction(function () use ($b, $price) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $price->delete();
            self::said('dropped', $b, $price->milk_customer_id === null ? null : MilkCustomer::query()->withoutGlobalScope('business')->find($price->milk_customer_id), $price);
        });
    }

    private static function said(string $what, Business $b, ?MilkCustomer $customer, MilkPrice $row): void
    {
        Audit::record('agri.livestock.milk.price.'.$what, $customer ?? $b, summary: (string) __('milk_customers.audit.price_'.$what, [
            'who' => $customer?->party?->name ?? __('milk_customers.prices.everybody', [], 'bn'), 'price' => $row->price_paisa === null ? __('milk_customers.prices.usual', [], 'bn') : Money::show($row->price_paisa), 'day' => Display::date(CarbonImmutable::parse($row->from_on)),
        ], 'bn'), meta: ['price_paisa' => $row->price_paisa, 'from_on' => $row->from_on->toDateString()], business: $b);
    }
}
