<?php

namespace App\Modules\MedGoods\Tests;

use App\Models\ProductCategory;
use App\Modules\MedGoods\Support\BrandSearch;
use App\Modules\MedGoods\Support\Medicines;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M83.01 By generic: what the shop has, same strength first, others marked; quick with 5,000. Added by hand (batch 46). */
class MedSearchTest extends TestCase
{
    use MedSetup;
    use RefreshDatabase;

    /** @return array<string, list<string>> brands by strength and form */
    private function seen(string $q): array
    {
        $out = [];
        foreach (BrandSearch::look($this->business, $q)[0]['blocks'] ?? [] as $b) {
            $out[($b['found'] ? '' : '! ').$b['strength'].' '.$b['form']] = array_map(fn ($r) => $r['med']->brand, $b['rows']);
        }

        return $out;
    }

    public function test_other_brands_of_the_same_generic(): void
    {
        $one = $this->med('Alfa', ['generic' => 'Drug X + Drug Y', 'strength' => '500 mg']);
        $two = $this->med('Beta', ['generic' => 'drug y+drug x', 'strength' => '500mg', 'company_name' => 'Moon Pharma']);
        $old = $this->med('Gama', ['generic' => 'Drug X + Drug Y', 'strength' => '500 mg']);
        $this->med('Delta', ['generic' => 'Drug X + Drug Y', 'strength' => '250 mg']);
        $this->med('Epsi', ['generic' => 'Drug X + Drug Y', 'strength' => '500 mg', 'form' => 'syrup']);
        $this->med('Other', ['generic' => 'Drug Z']);
        $this->buy($two, '2', 'strip', '10', 'B-1', '2027-03-31');
        $this->buy($old, '2', 'strip', '10', 'B-2', '2026-12-01', '2026-11-05'); // only out of date: not in the shop

        app()->setLocale('en');
        $found = $this->seen('alf');
        $this->assertSame(['500 mg Tablet', '! 250 mg Tablet', '! 500 mg Syrup'], collect($found)->keys()->sortBy(fn ($k) => str_starts_with($k, '!'))->values()->all());
        // In the shop on top, then the one looked for, then the rest.
        $this->assertSame(['Beta', 'Alfa', 'Gama'], $found['500 mg Tablet']);
        $this->assertNotContains('Other', array_merge(...array_values($found)));
        // By company, by a few letters of the generic, in any order of its parts, with Bangla digits.
        $this->assertSame(['Beta'], Medicines::search($this->business, 'moon')->pluck('brand')->all());
        $this->assertCount(5, Medicines::search($this->business, 'drug y + drug x'));
        $this->assertSame(['Delta'], Medicines::search($this->business, 'delta ২৫০')->pluck('brand')->all());
        $this->assertSame([], BrandSearch::look($this->business, '%'));

        app()->setLocale('bn');
        $page = $this->clean($this->get(route('panel.med_goods.search', ['q' => 'alfa'])));
        $page->assertSee('আলাদা শক্তি বা ধরন')->assertSee('ডাক্তার বা ফার্মাসিস্ট')->assertSee('২ পাতা')->assertSee('এখন নেই');
        $this->clean($this->get(route('panel.med_goods.show', $one->item_id)))->assertSee('Beta 500mg');
        $this->clean($this->get(route('panel.med_goods.search')));
        $this->get(route('panel.med_goods.search', ['q' => ['a']]))->assertOk();
    }

    public function test_five_thousand_medicines(): void
    {
        [$b, $unit, $cat] = [(string) $this->business->id, $this->unit('piece'), (string) ProductCategory::query()->where('key', 'medicine')->value('id')];
        DB::statement("INSERT INTO items (id, business_id, item_type, name, category_id, base_unit_id, sell_price, track_stock, status, created_at, updated_at) SELECT gen_random_uuid(), ?, 'goods', 'Brand '||n||' 500 mg', ?, ?, 2, true, 'active', now(), now() FROM generate_series(1, 5000) n", [$b, $cat, $unit]);
        DB::statement("INSERT INTO med_details (id, business_id, item_id, brand, generic, generic_key, strength, strength_key, form, same_key, sale_unit, created_at, updated_at) SELECT gen_random_uuid(), business_id, id, split_part(name, ' 500', 1), 'Generic '||(split_part(name, ' ', 2)::int % 300), 'generic '||(split_part(name, ' ', 2)::int % 300), '500 mg', '500mg', 'tablet', lower(name), 'piece', now(), now() FROM items WHERE business_id = ?", [$b]);
        DB::statement("INSERT INTO feed_goods (id, business_id, item_id, kind, keep_cool, created_at, updated_at) SELECT gen_random_uuid(), business_id, id, 'medicine', false, now(), now() FROM items WHERE business_id = ?", [$b]);

        DB::enableQueryLog();
        $start = microtime(true);
        $groups = BrandSearch::look($this->business, 'brand 12');
        $took = microtime(true) - $start;
        $count = count(DB::getQueryLog());
        $this->assertCount(30, collect($groups)->pluck('blocks')->flatten(1)->pluck('rows')->flatten(1)->where('found', true));
        $this->assertLessThanOrEqual(16, $count);
        $this->assertLessThan(1.5, $took);

        DB::flushQueryLog();
        BrandSearch::look($this->business, 'brand 4999');
        $this->assertLessThanOrEqual(16, count(DB::getQueryLog()));
        DB::flushQueryLog();
        $this->get(route('panel.med_goods.index', ['q' => 'generic 7']))->assertOk()->assertSee('Generic 7');
        $this->assertLessThan(60, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }
}
