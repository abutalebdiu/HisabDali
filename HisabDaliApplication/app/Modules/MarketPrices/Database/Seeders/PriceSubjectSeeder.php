<?php

namespace App\Modules\MarketPrices\Database\Seeders;

use App\Models\Crop;
use App\Modules\MarketPrices\Models\PriceSubject;
use Illuminate\Database\Seeder;

/** M29.01 What is priced from the start: every crop of the catalogue, milk and eggs. No prices and no markets: those are written by the admin. Added by hand (batch 25). */
class PriceSubjectSeeder extends Seeder
{
    public function run(): void
    {
        // Only a first list: what an admin deleted or changed does not come back.
        if (PriceSubject::query()->exists()) {
            return;
        }

        $place = 0;

        foreach (Crop::query()->active()->with('defaultUnit')->get() as $crop) {
            $unit = $crop->defaultUnit?->dimension === 'count' ? 'piece' : (in_array($crop->crop_group, ['rice', 'grain', 'tuber', 'fibre', 'oilseed'], true) ? 'maund' : 'kg');
            PriceSubject::query()->create(['key' => $crop->key, 'sort_of' => 'crop', 'crop_id' => $crop->getKey(), 'name_bn' => $crop->name_bn, 'name_en' => $crop->name_en, 'unit' => $unit, 'position' => $place += 10]);
        }

        foreach ([['egg_hen', 'egg', 'মুরগির ডিম', 'Hen eggs', 'hali'], ['egg_duck', 'egg', 'হাঁসের ডিম', 'Duck eggs', 'hali'], ['milk_cow', 'milk', 'গরুর দুধ', 'Cow milk', 'litre']] as [$key, $sort, $bn, $en, $unit]) {
            PriceSubject::query()->firstOrCreate(['key' => $key], ['sort_of' => $sort, 'name_bn' => $bn, 'name_en' => $en, 'unit' => $unit, 'position' => $place += 10]);
        }
    }
}
