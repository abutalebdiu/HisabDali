<?php

namespace App\Modules\MarketPrices\Database\Seeders;

use App\Models\Upazila;
use App\Models\User;
use App\Modules\Farm\Database\Seeders\FarmDemoSeeder;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\Markets;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\MarketPrices\Support\PriceException;
use App\Modules\MarketPrices\Support\Prices;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** M29.01 Made-up markets ("নমুনা") with made-up prices round the demo farm, for local use only: the sums say nothing about a real market. Added by hand (batch 25). */
class MarketPriceDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (PriceMarket::query()->where('name_bn', 'নয়াহাট (নমুনা)')->exists()) {
            return;
        }

        $markets = [];

        foreach ([['নয়াহাট (নমুনা)', 'Nayahat (sample)', 'haat', 'dhaka', 'সাভার', ['0', '3']], ['নদীর ঘাট আড়ত (নমুনা)', 'River arat (sample)', 'arat', 'dhaka', 'ধামরাই', null], ['শহর পাইকারি বাজার (নমুনা)', 'City market (sample)', 'city', 'gazipur', 'কালিয়াকৈর', null]] as [$bn, $en, $type, $district, $name, $days]) {
            $upazila = Upazila::findByDistrictKey($district, $name);

            if ($upazila !== null) {
                $markets[] = Markets::save(new PriceMarket, ['name_bn' => $bn, 'name_en' => $en, 'type' => $type, 'upazila_id' => $upazila->getKey(), 'days' => $days]);
            }
        }

        // Round made-up figures, one unit each.
        $subjects = PriceSubject::query()->whereIn('key', ['potato', 'rice', 'onion', 'egg_hen'])->get()->keyBy('key');
        $today = Carbon::parse(PriceBook::today());

        foreach ($markets as $m => $market) {
            foreach (['potato' => 100000, 'rice' => 100000, 'onion' => 5000, 'egg_hen' => 4000] as $key => $base) {
                for ($back = 40; $subjects->has($key) && $back >= 0; $back -= 4 + $m) {
                    $low = intdiv($base * (100 + (($back * 7 + $m * 5) % 13) - 6), 10000) * 100;
                    Prices::put($market, $subjects[$key], 'wholesale', $today->copy()->subDays($back)->toDateString(), $low, $low + intdiv($base, 2000) * 100, null, 'admin', null, null, 'নমুনা');
                }
            }
        }

        $farmer = User::query()->firstWhere('mobile', '+88'.FarmDemoSeeder::OWNER_MOBILE);

        if ($farmer !== null && $markets !== [] && $subjects->has('potato')) {
            try {
                Prices::tell($farmer, $markets[0], $subjects['potato'], 'wholesale', $today->toDateString(), 102000, null, null, null, 'নমুনা');
                Prices::tell($farmer, $markets[0], $subjects['onion'] ?? $subjects['potato'], 'wholesale', $today->toDateString(), 50000, null, null, null, 'নমুনা');
            } catch (PriceException) {
            }
        }
    }
}
