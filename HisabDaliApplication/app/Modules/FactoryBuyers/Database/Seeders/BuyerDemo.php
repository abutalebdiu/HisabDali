<?php

namespace App\Modules\FactoryBuyers\Database\Seeders;

use App\Models\Business;
use App\Modules\BakeOrders\Support\OrderBook;
use App\Modules\FactoryBuyers\Support\BuyerOrders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M70.05 For the demo factory: two orders of shops: one of mugs and buckets that is partly delivered and given to production for the rest, one that is new. Invented and marked নমুনা; the mobile numbers belong to nobody. Called by FactoryDemoSeeder once, inside its transaction. Added by hand (batch 42). */
final class BuyerDemo
{
    /** @param array<string, string> $goods bucket and mug => item id */
    public static function fill(Business $b, array $goods, string $by): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka');
        $day = fn (int $ahead) => $today->addDays($ahead)->toDateString();
        $order = fn (string $name, int $ahead, array $lines, array $more = []) => BuyerOrders::make($b, $more + ['form_key' => (string) Str::uuid(), 'party_name' => $name, 'needed_on' => $day($ahead), 'packing' => 'নমুনা: ২৫টা করে কার্টনে', 'lines' => array_map(fn (array $l) => ['item_id' => $goods[$l[0]], 'qty' => $l[1], 'rate' => $l[2]], $lines)], $by);
        $first = $order('নমুনা প্লাস্টিক স্টোর', 2, [['bucket', '200', '135'], ['mug', '150', '34']], ['buyer_number' => 'নমুনা-১২', 'paid' => '10000']);
        $lines = OrderBook::lines(collect([$first]))[(string) $first->getKey()];
        $of = fn (string $good) => (string) array_key_first(array_filter($lines, fn (array $l) => $l['item_id'] === $goods[$good]));
        BuyerOrders::hand($b, $first, ['form_key' => (string) Str::uuid(), 'day' => $today->toDateString(), 'lines' => [$of('bucket') => '100', $of('mug') => '150'], 'took_by' => 'নমুনা চালক', 'vehicle' => 'ভ্যান'], $by);
        BuyerOrders::produce($b, $first, ['form_key' => (string) Str::uuid(), 'lines' => [$of('bucket') => '50'], 'start_on' => $today->toDateString(), 'ready_on' => $day(2)], $by);
        $order('নমুনা হাউজওয়্যার', 6, [['mug', '300', '35']]);
    }
}
