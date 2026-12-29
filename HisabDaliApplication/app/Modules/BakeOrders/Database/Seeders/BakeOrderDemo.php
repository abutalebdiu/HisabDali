<?php

namespace App\Modules\BakeOrders\Database\Seeders;

use App\Models\Business;
use App\Modules\BakeOrders\Models\BakeOrder;
use App\Modules\BakeOrders\Support\BakeOrders;
use App\Modules\BakeOrders\Support\OrderBook;
use App\Modules\BakeOrders\Support\OrderSettings;
use App\Modules\BakeOrders\Support\Wares;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M67.03, called by the demo of the bakery (M67.01): a wedding
 * with an advance in some days, a birthday tomorrow, a milad handed over in
 * part today. Everything is invented and marked নমুনা; no mobile number. Safe
 * to run again. Added by hand (batch 40).
 */
final class BakeOrderDemo
{
    public static function fill(Business $b, string $userId): void
    {
        $items = Wares::all($b)->filter(fn (Item $i) => (float) $i->sell_price > 0)->take(3)->values();

        if (BakeOrders::query($b)->exists() || $items->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($b, $userId, $items) {
            $have = Goods::onHand($b, $items->map(fn (Item $i) => (string) $i->getKey())->all());
            // What there is most of, so that a part can be handed over.
            $most = $items->sortByDesc(fn (Item $i) => $have[(string) $i->getKey()] ?? 0)->first();
            self::order($b, 'নমুনা গ্রাহক, বিয়ে', 'wedding', 5, '11:00', $items->all(), 40, ['paid' => '1000', 'given_how' => 'take', 'place' => 'নমুনা কমিউনিটি সেন্টার', 'carry' => '300', 'packing' => '১ কেজির বাক্স'], $userId);
            self::order($b, 'নমুনা গ্রাহক, জন্মদিন', 'birthday', 1, '17:00', [$items->last()], 10, ['cake_words' => 'শুভ জন্মদিন'], $userId);
            $part = self::order($b, 'নমুনা গ্রাহক, মিলাদ', 'milad', 0, '15:00', [$most], 10, ['paid' => '50'], $userId);
            $some = min(5000, intdiv($have[(string) $most->getKey()] ?? 0, 4000) * 1000);

            if ($some > 0) {
                $line = (string) array_key_first(OrderBook::lines(collect([$part]))[(string) $part->getKey()]);
                BakeOrders::hand($b, $part, ['form_key' => (string) Str::uuid7(), 'day' => OrderSettings::today(), 'lines' => [$line => Num::format($some, 3)]], $userId);
            }
        });
    }

    /** @param list<Item> $items @param array<string, mixed> $more */
    private static function order(Business $b, string $name, string $occasion, int $in, string $hour, array $items, int $qty, array $more, string $userId): BakeOrder
    {
        $party = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE)->where('name', $name)->value('id');

        return BakeOrders::make($b, $more + ['form_key' => (string) Str::uuid7(), 'party_id' => $party, 'party_name' => $name, 'occasion' => $occasion, 'needed_on' => CarbonImmutable::parse(OrderSettings::today())->addDays($in)->toDateString(), 'needed_at' => $hour, 'given_how' => 'fetch', 'note' => 'নমুনা',
            'lines' => array_map(fn (Item $i) => ['item_id' => (string) $i->getKey(), 'qty' => (string) $qty, 'rate' => (string) $i->sell_price], $items)], $userId);
    }
}
