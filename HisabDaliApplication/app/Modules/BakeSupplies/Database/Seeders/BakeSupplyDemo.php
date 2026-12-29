<?php

namespace App\Modules\BakeSupplies\Database\Seeders;

use App\Models\Business;
use App\Modules\BakeOrders\Support\Wares;
use App\Modules\BakeSupplies\Models\BakeOutlet;
use App\Modules\BakeSupplies\Support\Outlets;
use App\Modules\BakeSupplies\Support\Supplies;
use App\Modules\BakeSupplies\Support\SupplySettings;
use App\Modules\BakeSupplies\Support\Takings;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\Stock\Models\StockLocation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M67.04, called by the demo of the bakery (M67.01): two tea
 * stalls and an own outlet, goods of yesterday, some back today, some money.
 * Everything is invented and marked নমুনা; no mobile number. Safe to run
 * again. Added by hand (batch 40).
 */
final class BakeSupplyDemo
{
    public static function fill(Business $b, string $userId): void
    {
        $items = Wares::all($b)->filter(fn (Item $i) => (float) $i->sell_price > 0);
        $have = Goods::onHand($b, $items->keys()->all());
        // What there is most of; half of it stays in the shop.
        $id = (string) $items->keys()->sortByDesc(fn (string $k) => $have[$k] ?? 0)->first();
        $some = min(12, intdiv($have[$id] ?? 0, 8000));

        if (Outlets::query($b)->exists() || $some < 1) {
            return;
        }

        DB::transaction(function () use ($b, $userId, $id, $some) {
            $today = SupplySettings::today();
            $before = CarbonImmutable::parse($today)->subDay()->toDateString();
            $shops = array_map(fn (string $name) => Outlets::add($b, ['kind' => 'shop', 'party_id' => Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE)->where('name', $name)->value('id'), 'party_name' => $name, 'credit_days' => 7, 'note' => 'নমুনা'], $userId), ['নমুনা চায়ের দোকান ১', 'নমুনা চায়ের দোকান ২']);
            $store = StockLocation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('name', 'নমুনা আউটলেট')->value('id');
            $own = Outlets::add($b, ['kind' => 'own', 'stock_location_id' => $store, 'store_name' => 'নমুনা আউটলেট', 'note' => 'নমুনা'], $userId);

            foreach ([...$shops, $own] as $o) {
                Outlets::setGoods($b, $o, $before, [$id => ['usual' => true, 'price' => null]], $userId);
                self::stop($b, $o, $before, $id, $some, 0, $userId);
            }

            self::stop($b, $shops[0], $today, $id, $some, $some > 1 ? 1 : 0, $userId);
            Takings::save($b, ['form_key' => (string) Str::uuid7(), 'day' => $today, 'paid' => [(string) $shops[0]->getKey() => '5']], $userId);
        });
    }

    private static function stop(Business $b, BakeOutlet $o, string $day, string $item, int $give, int $back, string $userId): void
    {
        Supplies::save($b, $o, ['form_key' => (string) Str::uuid7(), 'day' => $day, 'note' => 'নমুনা', 'goods' => [$item => ['give' => (string) $give, 'back' => (string) $back]]], $userId);
    }
}
