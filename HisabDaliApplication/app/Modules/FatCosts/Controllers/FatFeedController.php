<?php

namespace App\Modules\FatCosts\Controllers;

use App\Models\Business;
use App\Modules\DairyCosts\Controllers\DairyFeedController;
use App\Modules\DairyCosts\Models\DairyFeeding;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCosts\Requests\FatFeedRequest;
use App\Modules\FatCosts\Support\FatFarm;
use App\Modules\FatCosts\Support\FatFeedings;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;

/** M59.02 Today's feed of the fattening farm: the page of M58.04 with lots and shares by weight. Added by hand (batch 36). */
class FatFeedController extends DairyFeedController
{
    protected const PAGE = 'panel.fat_costs.feed';

    protected const VIEWS = 'fat_costs::feed';

    protected const WORDS = 'fat_costs.feed';

    public function save(FatFeedRequest $request): RedirectResponse
    {
        return $this->kept($request);
    }

    protected function write(Business $business, array $data, string $userId): DairyFeeding
    {
        return FatFeedings::write($business, $data, $userId);
    }

    protected function again(Business $business, DairyFeeding $first, string $day, string $formKey, string $userId): DairyFeeding
    {
        return FatFeedings::repeat($business, $first, $day, $formKey, $userId);
    }

    /** Lots with living animals, and how many were weighed. */
    protected function more(Business $business, Collection $cows): array
    {
        $of = array_count_values(array_intersect_key(FatFarm::lotOf($business), $cows->keyBy(fn (LivestockUnit $u) => (string) $u->getKey())->all()));
        $weights = FatFarm::weights($business, $cows->map(fn (LivestockUnit $u) => (string) $u->getKey())->all());

        return ['lots' => array_map(fn (string $name, string $id) => ['id' => $id, 'name' => $name, 'n' => $of[$id] ?? 0], $names = FatCattle::lots($business), array_map(strval(...), array_keys($names))), 'weighed' => count(array_filter($weights, fn (array $w) => ($w['last'] ?? null) !== null))];
    }
}
