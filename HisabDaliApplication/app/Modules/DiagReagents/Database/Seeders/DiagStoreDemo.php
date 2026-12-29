<?php

namespace App\Modules\DiagReagents\Database\Seeders;

use App\Models\Business;
use App\Models\Unit;
use App\Modules\DiagReagents\Models\DiagReagent;
use App\Modules\DiagReagents\Support\Reagents;
use App\Modules\DiagReagents\Support\TestSupplies;
use App\Modules\DiagReferrers\Support\Referrers;
use App\Modules\DiagTests\Support\Tests;
use Carbon\CarbonImmutable;

/**
 * M77.03, M77.04 The demo centre (DiagBills\Database\Seeders\DiagDemoSeeder
 * calls it): two doctors without rates or money, four things with lots, one
 * of them soon out of date, and what some tests take. All of it invented.
 * Added by hand (batch 45).
 */
final class DiagStoreDemo
{
    public static function fill(Business $b, string $userId): void
    {
        if (DiagReagent::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->exists() || Reagents::categoryId() === null) {
            return;
        }

        foreach (['ডা. নমুনা এক', 'ডা. নমুনা দুই'] as $name) {
            Referrers::save($b, null, ['party_name' => $name], $userId);
        }

        $units = Unit::query()->whereIn('key', ['piece', 'box', 'ml'])->pluck('id', 'key')->map(strval(...));
        $day = CarbonImmutable::parse(Reagents::today());
        $made = [];

        // name, kind, unit, in a box, price, how much, days until it is out of date, cool, one gives
        foreach ([
            ['নমুনা রিএজেন্ট', 'reagent', 'ml', null, '8', '500', 200, true, null], ['নমুনা কিট', 'kit', 'piece', '50', '20', '80', 20, true, 50],
            ['নমুনা রক্তের টিউব', 'tube', 'piece', '100', '6', '300', 400, false, 100], ['নমুনা এক্স-রে ফিল্ম', 'film', 'piece', null, '70', '40', 500, false, null],
        ] as [$name, $kind, $unit, $pack, $price, $qty, $days, $cool, $each]) {
            $made[$kind] = (string) Reagents::create($b, ['item_type' => 'goods', 'track_stock' => true, 'name' => $name, 'category_id' => Reagents::categoryId(), 'base_unit_id' => $units[$unit], 'pack_unit_id' => $pack === null ? null : $units['box'], 'pack_factor' => $pack, 'buy_price' => $price],
                ['kind' => $kind, 'keep_cool' => $cool, 'tests_each' => $each], ['qty' => $qty, 'rate' => $price, 'unit_id' => $units[$unit], 'date' => $day->subDays(15)->toDateString(), 'lot_no' => null, 'expires_on' => $day->addDays($days)->toDateString()], $userId)->item_id;
        }

        $row = fn (string $kind, string $qty, string $unit) => ['item_id' => $made[$kind], 'qty' => $qty, 'unit_id' => $units[$unit]];
        $lists = ['blood' => [[$row('tube', '1', 'piece'), $row('reagent', '0.5', 'ml')], [$row('tube', '1', 'piece'), $row('kit', '1', 'piece')]], 'xray' => [[$row('film', '1', 'piece')]]];

        foreach (Tests::of($b)->groupBy('kind') as $kind => $tests) {
            foreach ($tests->values() as $i => $test) {
                isset($lists[$kind][$i]) && TestSupplies::save($test, $lists[$kind][$i], $userId);
            }
        }
    }
}
