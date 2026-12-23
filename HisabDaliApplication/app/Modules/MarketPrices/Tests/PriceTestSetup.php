<?php

namespace App\Modules\MarketPrices\Tests;

use App\Models\User;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\Markets;
use App\Modules\MarketPrices\Support\Prices;
use App\Modules\MarketPrices\Support\PriceSettings;
use Illuminate\Support\Carbon;

/** Markets, potatoes (by the maund) and eggs (by the hali) for the tests; today is 23 December 2026, a Wednesday. */
trait PriceTestSetup
{
    use MakesPlaces;

    /** @var array<string, PriceMarket> */
    protected array $markets = [];

    protected PriceSubject $potato;

    protected PriceSubject $egg;

    protected string $today = '2026-12-23';

    protected function seedPrices(): void
    {
        Carbon::setTestNow(Carbon::parse($this->today.' 12:00', 'Asia/Dhaka'));
        PriceSettings::fake(null);
        $this->seedPlace();

        foreach (['savar' => 'নয়াহাট', 'dhamrai' => 'ঘাট বাজার', 'kaliakair' => 'বড় আড়ত', 'sherpur' => 'দূরের হাট'] as $key => $name) {
            $this->markets[$key] = Markets::save(new PriceMarket, ['name_bn' => $name, 'name_en' => ucfirst($key).' market', 'type' => 'haat', 'upazila_id' => $this->upazilas[$key]->getKey()]);
        }

        $this->potato = PriceSubject::query()->create(['key' => 'potato', 'sort_of' => 'other', 'name_bn' => 'আলু', 'name_en' => 'Potato', 'unit' => 'maund', 'grades' => "মাঝারি\nবড়"]);
        $this->egg = PriceSubject::query()->create(['key' => 'egg', 'sort_of' => 'egg', 'name_bn' => 'ডিম', 'name_en' => 'Eggs', 'unit' => 'hali', 'position' => 5]);
    }

    protected function price(string $market, int $taka, int $back = 0, ?int $high = null, ?PriceSubject $subject = null, string $kind = 'wholesale'): MarketPrice
    {
        return Prices::put($this->markets[$market], $subject ?? $this->potato, $kind, $this->day($back), $taka * 100, $high === null ? null : $high * 100);
    }

    protected function tell(User $user, int $taka, string $market = 'savar', int $back = 0): MarketPrice
    {
        return Prices::tell($user, $this->markets[$market], $this->potato, 'wholesale', $this->day($back), $taka * 100);
    }

    protected function day(int $back = 0): string
    {
        return Carbon::parse($this->today)->subDays($back)->toDateString();
    }

    protected function tearDown(): void
    {
        PriceSettings::fake(null);
        Carbon::setTestNow();
        parent::tearDown();
    }
}
