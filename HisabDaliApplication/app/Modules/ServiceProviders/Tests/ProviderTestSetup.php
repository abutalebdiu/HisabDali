<?php

namespace App\Modules\ServiceProviders\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Business\BusinessSetup;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Short ways to a small catalogue of its own and to providers that can be
 * booked. The clock stands at Sunday 27 December 2026, 8 in the morning in
 * Bangladesh; call stopProviderClock() in tearDown. Added by hand (batch 22).
 */
trait ProviderTestSetup
{
    protected function startProviderClock(): void
    {
        $this->travelTo(Carbon::parse('2026-12-27 08:00', 'Asia/Dhaka'));
        ServiceSettings::fake();
    }

    protected function stopProviderClock(): void
    {
        ServiceSettings::fake(null);
        $this->travelBack();
    }

    /** @param list<array{0: string, 1: string}> $options [bn, en] */
    protected function serviceItem(string $slug = 'test-ac-wash', string $type = ServiceItem::FIXED, array $options = [['১ টন', '1 ton'], ['২ টন', '2 ton']], string $kind = 'test-ac'): ServiceItem
    {
        $category = ServiceCategory::query()->where('slug', $kind)->first() ?? ServiceCategory::query()->create(['slug' => $kind, 'icon' => 'A', 'name_bn' => 'পরীক্ষার এসি', 'name_en' => 'Test AC']);
        $item = ServiceItem::query()->create(['service_category_id' => $category->getKey(), 'slug' => $slug, 'icon' => 'A', 'name_bn' => 'সেবা '.$slug, 'name_en' => 'Service '.$slug, 'price_type' => $type, 'minutes' => 60]);

        foreach ($options as $i => [$bn, $en]) {
            ServiceOption::query()->create(['service_item_id' => $item->getKey(), 'name_bn' => $bn, 'name_en' => $en, 'position' => $i]);
        }

        return $item->load(['category', 'options']);
    }

    /** All days, 9 to 20. @return array<int, list<string>> */
    protected function fullWeek(): array
    {
        return array_fill(0, 7, ['09-11', '11-13', '14-16', '16-18', '18-20']);
    }

    /**
     * A provider of its own business of the type "repair", let in and free all week.
     *
     * @param  list<array{0: ServiceItem, 1: list<int|null>|int|null}>  $offers  item and taka for each option, or the visit charge of a quoted one
     * @param  array<string, mixed>  $over  name, district, upazila, areas [[district, upazila|null]], visit (taka), at_once, week, state, owner (User)
     */
    protected function provider(array $offers = [], array $over = []): Provider
    {
        $business = $this->repairBusiness($over['owner'] ?? null);
        $district = $over['district'] ?? 'dhaka';
        $upazila = $over['upazila'] ?? 'সাভার';
        $p = Providers::save($business, [
            'name' => $over['name'] ?? 'পরীক্ষার মিস্ত্রি', 'kind' => $over['kind'] ?? 'solo', 'experience_years' => $over['years'] ?? 5, 'about' => $over['about'] ?? null, 'district' => $district, 'upazila' => $upazila,
            'visit_paisa' => isset($over['visit']) ? $over['visit'] * 100 : null, 'at_once' => $over['at_once'] ?? 1,
        ], array_map(fn (array $a) => ['district' => $a[0], 'upazila' => $a[1]], $over['areas'] ?? [[$district, null]]));
        $rows = [];

        foreach ($offers as [$item, $taka]) {
            $prices = [];
            foreach ($item->isQuoted() ? [] : (array) $taka as $i => $one) {
                if ($one !== null) {
                    $prices[(string) $item->options[$i]->getKey()] = $one * 100;
                }
            }
            $rows[(string) $item->getKey()] = ['on' => true, 'visit_paisa' => $item->isQuoted() && $taka !== null ? (int) $taka * 100 : null, 'note' => null, 'prices' => $prices];
        }

        Offers::save($p, collect(array_column($offers, 0)), $rows);
        Providers::setWeek($p, $over['week'] ?? $this->fullWeek());
        $p->refresh()->forceFill(['state' => $over['state'] ?? Provider::ACTIVE, 'decided_at' => now()])->save();

        return $p->refresh()->load(['areas', 'business']);
    }

    protected function repairBusiness(?User $owner = null): Business
    {
        return BusinessSetup::create($owner ?? User::factory()->create(), ['name' => 'মেরামতের দোকান '.Str::random(5), 'type' => 'repair', 'district' => 'dhaka', 'upazila' => 'সাভার']);
    }
}
