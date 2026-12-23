<?php

namespace App\Modules\PriceBoard\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Crop;
use App\Models\District;
use App\Models\Division;
use App\Models\Operation;
use App\Models\Upazila;
use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\Prices;
use App\Modules\MarketPrices\Support\PriceSettings;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** A farm in Savar on 23 December 2026, three markets near and far, and prices told of them. Added by hand (batch 25). */
trait PriceBoardSetup
{
    protected Business $business;

    protected User $user;

    protected PriceMarket $savar;

    protected PriceMarket $dhamrai;

    protected PriceMarket $gazipur;

    protected PriceSubject $rice;

    protected PriceSubject $potato;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-23 19:10', 'Asia/Dhaka')->utc());
        PriceSettings::fake();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class, CropSeeder::class, EntityTypeSeeder::class]);

        $division = Division::query()->firstOrCreate(['key' => 'dhaka'], ['name_bn' => 'ঢাকা', 'name_en' => 'Dhaka']);
        $dhaka = District::query()->firstOrCreate(['key' => 'dhaka'], ['division_id' => $division->getKey(), 'name_bn' => 'ঢাকা', 'name_en' => 'Dhaka']);
        $gazipur = District::query()->firstOrCreate(['key' => 'gazipur'], ['division_id' => $division->getKey(), 'name_bn' => 'গাজীপুর', 'name_en' => 'Gazipur']);
        $this->savar = $this->market('সাভার হাট', 'Savar Haat', $dhaka, 'সাভার', 'Savar');
        $this->dhamrai = $this->market('ধামরাই বাজার', 'Dhamrai Bazar', $dhaka, 'ধামরাই', 'Dhamrai');
        $this->gazipur = $this->market('কাপাসিয়া আড়ত', 'Kapasia Arat', $gazipur, 'কাপাসিয়া', 'Kapasia');
        $this->rice = $this->subject('rice', 'ধান', 'Paddy', 'maund', Crop::where('key', 'rice')->value('id'));
        $this->potato = $this->subject('potato', 'আলু', 'Potato', 'kg', Crop::where('key', 'potato')->value('id'));

        $owner = $this->signInOwner('farm');
        [$this->business, $this->user] = [$owner['business'], $owner['user']];
        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M29'], ['enabled' => true]);
        $this->freshAccess();
        $this->openBusinessAs($this->user, $this->business);
    }

    protected function market(string $bn, string $en, District $district, string $upazila, string $upazilaEn): PriceMarket
    {
        $place = Upazila::query()->where('district_id', $district->getKey())->where('name_bn', $upazila)->first() ?? Upazila::query()->create(['district_id' => $district->getKey(), 'name_bn' => $upazila, 'name_en' => $upazilaEn]);
        $market = new PriceMarket(['name_bn' => $bn, 'name_en' => $en, 'upazila_id' => $place->getKey()]);
        $market->forceFill(['district_id' => $district->getKey(), 'division_id' => $district->division_id])->save();

        return $market;
    }

    protected function subject(string $key, string $bn, string $en, string $unit, ?string $cropId = null, string $sort = 'crop'): PriceSubject
    {
        return PriceSubject::query()->updateOrCreate(['key' => $key], ['name_bn' => $bn, 'name_en' => $en, 'unit' => $unit, 'crop_id' => $cropId, 'sort_of' => $sort, 'is_active' => true]);
    }

    /** A checked wholesale price: taka for the unit of the thing. */
    protected function price(PriceMarket $market, PriceSubject $subject, string $day, int $low, ?int $high = null, string $kind = 'wholesale'): void
    {
        Prices::put($market, $subject, $kind, $day, $low * 100, ($high ?? $low) * 100);
    }

    protected function cycle(string $crop, string $status = 'active'): Operation
    {
        $cycle = new Operation;
        $cycle->forceFill(['business_id' => $this->business->getKey(), 'operation_type' => Operation::CROP_CYCLE, 'code' => 'CC-'.Str::upper(Str::random(5)), 'title' => 'পরীক্ষার চক্র', 'status' => $status,
            'starts_on' => now()->subMonths(4)->toDateString(), 'crop_id' => Crop::where('key', $crop)->value('id')])->save();

        return $cycle;
    }

    protected function english(): static
    {
        return $this->withSession(['locale' => 'en']);
    }

    /** The page has no word that is missing in the language files. */
    protected function assertAllWords(string $html): void
    {
        preg_match_all('/\b(?:price_board|market_prices)\.[a-z_]+(?:\.[a-z0-9_]+)*/', preg_replace('/(?:href|action)="[^"]*"/', '', $html), $found);
        $this->assertSame([], array_values(array_unique($found[0])));
    }
}
