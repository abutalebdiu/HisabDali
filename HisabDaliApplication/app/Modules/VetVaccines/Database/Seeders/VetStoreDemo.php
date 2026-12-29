<?php

namespace App\Modules\VetVaccines\Database\Seeders;

use App\Models\Business;
use App\Models\Unit;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Support\Goods;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesService;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetVaccines\Support\Consents;
use App\Modules\VetVaccines\Support\Kinds;
use App\Modules\VetVaccines\Support\Vaccines;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M78.03, M78.04 Part of the demo of a vet clinic (VetVisits\Database\Seeders\
 * VetDemoSeeder): medicine and vaccines with lots, one soon out of date, one
 * sold at the counter; vaccines with a next day that has passed, that is
 * today and that comes. Names, prices and days are invented and are no
 * advice. Nothing is written twice. Added by hand (batch 45).
 */
final class VetStoreDemo
{
    /** name, kind, buy, sell (taka), how many, lot, days until its end */
    private const GOODS = [
        ['কৃমির ওষুধ (নমুনা)', 'medicine', '35', '50', '20', 'NW-11', 400], ['জ্বরের ওষুধ (নমুনা)', 'medicine', '18', '25', '12', 'NF-04', 20],
        ['গরুর টিকা (নমুনা)', 'vaccine', '90', '150', '10', 'NV-21', 200], ['ভিটামিন (নমুনা)', 'supplement', '120', '160', '6', 'NM-02', 300],
    ];

    public static function fill(Business $b, string $by): void
    {
        if (FeedGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->exists() || Vaccines::query($b)->exists()) {
            return;
        }

        DB::transaction(function () use ($b, $by) {
            $day = fn (int $ahead) => CarbonImmutable::now('Asia/Dhaka')->addDays($ahead)->toDateString();
            $unit = (string) Unit::query()->where('key', 'piece')->value('id');
            $items = [];

            foreach (self::GOODS as [$name, $kind, $buy, $sell, $qty, $lot, $ends]) {
                $items[$name] = (string) Goods::create($b, ['item_type' => 'goods', 'name' => $name, 'category_id' => Goods::categoryId($kind), 'base_unit_id' => $unit, 'buy_price' => $buy, 'sell_price' => $sell, 'track_stock' => true, 'low_stock_qty' => '5'],
                    ['kind' => $kind, 'keep_cool' => $kind === 'vaccine', 'note' => 'নমুনা তথ্য'], ['qty' => $qty, 'unit_id' => $unit, 'rate' => $buy, 'date' => $day(-20), 'lot_no' => $lot, 'expires_on' => $day($ends)], $by)->item_id;
            }

            // One sale at the counter, to somebody who paid at once.
            SalesService::createSale($b, ['voucher_date' => $day(-4), 'notes' => 'নমুনা', 'items' => [['item_id' => $items['কৃমির ওষুধ (নমুনা)'], 'unit_id' => $unit, 'qty' => '2', 'rate' => '50', 'stock_location_id' => SalesForms::defaultStore($b)]], 'payments' => [['account_id' => SalesBook::cashAccountId($b), 'amount' => '100']]], $by);

            Kinds::save($b, null, ['name' => 'গরুর টিকা (নমুনা)', 'species' => 'cow', 'again_n' => 6, 'again_unit' => 'month', 'note' => 'নমুনা']);
            $animals = VetAnimal::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('state', VetAnimal::HERE)->orderBy('created_at')->orderBy('id')->get()->groupBy('species');
            $lot = (string) DB::table('lots')->where('item_id', $items['গরুর টিকা (নমুনা)'])->value('id');

            // species, how many days ago, the next day from today (null: by the own list), out of the stock
            foreach ([['cow', 5, null, true], ['goat', 30, 3, false], ['dog', 25, 0, false], ['chicken', 20, -2, false]] as [$species, $ago, $next, $stock]) {
                $animal = $animals->get($species)?->first();
                $animal === null || Vaccines::give($b, ['form_key' => (string) Str::uuid(), 'animals' => [(string) $animal->getKey()], 'name' => $stock ? null : 'টিকা (নমুনা)', 'stock' => $stock ? 'lot:'.$lot : null, 'given_on' => $day(-$ago), 'next_on' => $next === null ? null : $day($next), 'note' => 'নমুনা'], $by);
            }
            // One owner said yes to SMS; the switch stays off.
            ($goat = $animals->get('goat')?->first()) === null || Consents::set($b, (string) $goat->party_id, true, $by);
        });
    }
}
