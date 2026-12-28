<?php

namespace App\Modules\PriceChanges\Database\Seeders;

use App\Models\Business;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\PriceChanges\Support\ChangeGoods;
use App\Modules\PriceChanges\Support\PriceChanges;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M64.04 For the demo shop of building materials: rod went up a week ago, cement will in five days. Invented prices, marked নমুনা; once only. Called by HardwareDemoSeeder. Added by hand (batch 39). */
final class PriceChangeDemo
{
    public static function fill(Business $b, string $by): void
    {
        if (PriceChanges::query($b)->exists()) {
            return;
        }

        $goods = BuildGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with(['item.baseUnit', 'item.packUnit', 'item.stockCost'])->get();
        $day = fn (int $in) => CarbonImmutable::now('Asia/Dhaka')->addDays($in)->toDateString();

        foreach ([['rod', -7, 'নমুনা চিঠি ১২', '90000', '94500'], ['cement', 5, 'নমুনা চিঠি ৩', '510', '540']] as [$kind, $in, $words, $buy, $sell]) {
            $of = $goods->where('kind', $kind);
            $rows = $of->isEmpty() ? [] : ChangeGoods::of($b, $of->pluck('item')->values(), $of->pluck('kind', 'item_id')->all());
            $rows === [] || PriceChanges::save($b, null, ['form_key' => (string) Str::uuid(), 'brand' => 'নমুনা', 'holds_from' => $day($in), 'words' => $words,
                'lines' => array_map(fn (array $r) => ['unit' => $r['unit_id'], 'old_buy' => $r['old_buy'] === null ? null : number_format($r['old_buy'] / 100, 2, '.', ''), 'new_buy' => $buy, 'new_sell' => $sell], $rows)], true, $by);
        }
    }
}
