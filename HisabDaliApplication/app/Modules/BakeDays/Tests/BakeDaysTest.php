<?php

namespace App\Modules\BakeDays\Tests;

use App\Models\Voucher;
use App\Modules\BakeDays\Support\DayClose;
use App\Modules\BakeDays\Support\DayFigures;
use App\Modules\BakeDays\Support\DayReport;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeGoods\Tests\BakeSetup;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M67.02 The end of the day: figures out of the movements, waste or a wrong count, once, only today and yesterday; the list of waste and the report. Added by hand (batch 40). */
class BakeDaysTest extends TestCase
{
    use BakeSetup, RefreshDatabase;

    private function sell(string $key, string $qty, string $rate, string $day = '2027-01-14'): Voucher
    {
        $item = Item::query()->withoutGlobalScope('business')->findOrFail($this->goods[$key]);

        return SalesService::createSale($this->business, ['voucher_date' => $day, 'party_id' => null, 'notes' => null, 'items' => [['item_id' => $item->id, 'qty' => $qty, 'unit_id' => (string) $item->base_unit_id, 'stock_location_id' => (string) $this->store()->id, 'rate' => $rate]],
            'payments' => [['account_id' => (string) DB::table('accounts')->where('business_id', $this->business->id)->where('code', '1010')->value('id'), 'amount' => (string) ((int) $qty * (int) $rate)]]], (string) $this->user->id)[0];
    }

    /** Sandesh and rasgulla with a recipe and enough sugar. */
    private function ready(): void
    {
        $this->stock('sugar', 100, 12800);
        $this->recipe('sandesh', '1', ['sugar' => ['500', 'gram']]);
        $this->recipe('rasgulla', '100', ['sugar' => ['1', 'kg']]);
    }

    /** @param array<string, array<string, mixed>> $rows key => row @return array<string, mixed> */
    private function form(array $rows, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'rows' => array_combine(array_map(fn (string $k) => $this->goods[$k], array_keys($rows)), $rows)];
    }

    private function should(string $key, string $day = '2027-01-14'): int
    {
        return DayFigures::of($this->business, [$this->goods[$key]], $day, $day, (string) $this->store()->id)[$this->goods[$key]]['end'];
    }

    public function test_the_figures_of_a_day_come_from_the_movements_and_add_up(): void
    {
        $this->ready();
        $this->bake('sandesh', 5, [], '2027-01-13');
        $this->sell('sandesh', '2', '600', '2027-01-13');
        $wrong = $this->bake('sandesh', 7);
        $this->bake('sandesh', 4);
        \App\Modules\BakeBatches\Support\Batches::undo($wrong, 'Written wrongly', (string) $this->user->id);
        $sale = $this->sell('sandesh', '3', '600');
        SalesService::createReturn($this->business, $sale, ['voucher_date' => '2027-01-14', 'lines' => [(string) $sale->lines()->where('line_kind', 'item')->value('id') => ['qty' => '1']], 'refunds' => [['account_id' => (string) DB::table('accounts')->where('business_id', $this->business->id)->where('code', '1010')->value('id'), 'amount' => '600']], 'return_reason' => 'Too many'], (string) $this->user->id);
        $outlet = new StockLocation;
        $outlet->forceFill(['business_id' => $this->business->id, 'name' => 'Outlet', 'kind' => $this->store()->kind, 'status' => 'active'])->save();
        $item = Item::query()->withoutGlobalScope('business')->findOrFail($this->goods['sandesh']);
        $by = ['item_id' => $item->id, 'unit_id' => (string) $item->base_unit_id, 'date' => '2027-01-14'];
        Adjustments::create($this->business, 'transfer', $by + ['store_id' => (string) $this->store()->id, 'to_store_id' => $outlet->id, 'qty' => '2'], userId: (string) $this->user->id);
        Adjustments::create($this->business, 'damage', $by + ['store_id' => (string) $this->store()->id, 'qty' => '0.5', 'reason' => 'Fell down'], userId: (string) $this->user->id);

        $f = DayFigures::of($this->business, [$this->goods['sandesh']], '2027-01-14', '2027-01-14', (string) $this->store()->id)[$this->goods['sandesh']];
        $this->assertSame(['start' => 3000, 'made' => 4000, 'sale' => 3000, 'sale_back' => 1000, 'out' => 2000, 'in' => 0, 'waste' => 500, 'other' => 0, 'sold' => 2000, 'end' => 2500], $f);
        // All stores together, and day by day, end at what is in the stock.
        $all = DayFigures::of($this->business, array_values($this->goods), '2027-01-01', '2027-01-14');
        foreach ($this->goods as $key => $id) {
            $this->assertSame($this->held($key)[0], $all[$id]['end'], $key);
        }
        $days = DayFigures::byDay($this->business, $this->goods['sandesh'], '2027-01-01', '2027-01-14');
        $this->assertSame([['2027-01-13', '2027-01-14'], 3000, 4500], [array_keys($days), $days['2027-01-13']['end'], $days['2027-01-14']['end']]);

        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.bake_days.index')))->assertSee('থাকার কথা')->assertSee('আউটলেটে গেল')->assertSee('(বিক্রির ফেরত ১ বাদ দিয়ে)', false);
        $this->clean($this->get(route('panel.bake_days.index', ['store' => $outlet->id])))->assertSee('আউটলেট থেকে এলো');
        $this->clean($this->get(route('panel.bake_days.report')))->assertSee('৪.৫');
        $this->clean($this->get(route('panel.bake_days.report', ['item' => $this->goods['sandesh']])))->assertSee('১৩-০১-২০২৭');
        $this->clean($this->get(route('panel.bake_days.print', 'report')))->assertSee('Sandesh');
        $this->get(route('panel.bake_days.export', ['what' => 'report', 'item' => $this->goods['sandesh']]))->assertOk();
    }

    public function test_what_is_missing_is_waste_or_a_wrong_count_as_he_says(): void
    {
        $this->ready();
        $this->bake('sandesh', 5);
        $this->bake('rasgulla', 100);
        $this->sell('sandesh', '2', '600');
        $this->asMember($this->user, $this->business);
        $form = $this->form(['sandesh' => ['left' => '২.২৫', 'seen' => '3000', 'way' => 'waste', 'reason' => 'stale'], 'rasgulla' => ['left' => '৯৭', 'seen' => '100000', 'way' => 'count'], 'flour' => ['left' => '1', 'seen' => '0']]);
        $this->post(route('panel.bake_days.store'), $form)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('panel.bake_days.store'), $form)->assertSessionHas('success');
        $this->assertSame([2250, 97000], [$this->held('sandesh')[0], $this->held('rasgulla')[0]]);
        // 0.75 kilo at 500 gram of sugar for ৳128: ৳48 thrown away; 3 pieces at ৳1.28 only counted.
        $this->assertSame([4800, 384], [$this->net('5230'), $this->net('5910')]);
        $this->assertBooksHoldTheStock();
        $this->assertSame([['waste', 'stale'], ['count', null]], DB::table('bake_day_lines')->orderByDesc('way')->get()->map(fn ($r) => [$r->way, $r->reason])->all());

        // Nothing missing: nothing written.
        $this->post(route('panel.bake_days.store'), $this->form(['sandesh' => ['left' => '2.25', 'seen' => '2250']]))->assertSessionHas('success', 'সব মিলে গেছে, কিছু বদলাতে হয়নি।');
        $this->assertSame(2, StockEntry::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    public function test_it_is_refused_in_plain_words_and_nothing_is_written(): void
    {
        $this->ready();
        $this->bake('sandesh', 5);
        $this->bake('rasgulla', 10);
        $this->asMember($this->user, $this->business);
        $s = 'rows.'.$this->goods['sandesh'].'.';
        $post = fn (array $row, array $more = []) => $this->post(route('panel.bake_days.store'), $this->form(['rasgulla' => ['left' => '9', 'seen' => '10000', 'way' => 'count'], 'sandesh' => $row + ['seen' => '5000']], $more));
        $post(['left' => '4'])->assertSessionHasErrors($s.'way');
        $post(['left' => '4', 'way' => 'waste'])->assertSessionHasErrors($s.'reason');
        $post(['left' => '6', 'way' => 'waste', 'reason' => 'stale'])->assertSessionHasErrors($s.'way');
        $post(['left' => '4', 'way' => 'waste', 'reason' => 'stolen'])->assertSessionHasErrors($s.'reason');
        $post(['left' => '4', 'way' => 'waste', 'reason' => 'stale', 'seen' => '4000'])->assertSessionHasErrors($s.'left');
        $post(['left' => ['4'], 'way' => ['waste']])->assertSessionHasErrors([$s.'left', $s.'way']);
        $post(['left' => '4', 'way' => 'count'], ['day' => '2027-01-12'])->assertSessionHasErrors('day');
        $post(['left' => '4', 'way' => 'count'], ['day' => '2027-01-15'])->assertSessionHasErrors('day');
        $this->from(route('panel.bake_days.index'))->post(route('panel.bake_days.store'), $this->form(['sandesh' => ['left' => '', 'seen' => '5000', 'way' => 'count']]))->assertSessionHasErrors(['rows' => 'অন্তত একটার ঘরে কত আছে লিখুন। কিছুই না থাকলে ০ লিখুন।']);
        $this->assertSame([0, 0, 5000], [DB::table('bake_day_lines')->count(), DB::table('stock_entries')->where('business_id', $this->business->id)->count(), $this->held('sandesh')[0]]);

        // More than the books say is fine when he says the count is right; yesterday can still be written.
        $post(['left' => '6', 'way' => 'count'])->assertSessionHasNoErrors();
        $this->assertSame(6000, $this->should('sandesh'));
        $this->clean($this->get(route('panel.bake_days.index', ['day' => '2027-01-12'])))->assertDontSee('name="rows[', false)->assertSee('আজ আর গতকালের হিসাব');
    }

    public function test_the_list_of_waste_by_good_and_reason_and_taking_it_back(): void
    {
        $this->ready();
        $this->bake('sandesh', 10);
        $by = (string) $this->user->id;
        DayClose::write($this->business, (string) Str::uuid(), '2027-01-14', null, [$this->goods['sandesh'] => ['left' => 9000, 'seen' => 10000, 'way' => 'waste', 'reason' => 'burnt']], $by);
        $item = Item::query()->withoutGlobalScope('business')->findOrFail($this->goods['sandesh']);
        Adjustments::create($this->business, 'damage', ['item_id' => $item->id, 'store_id' => (string) $this->store()->id, 'qty' => '1', 'unit_id' => (string) $item->base_unit_id, 'reason' => 'From the common page', 'date' => '2027-01-14'], userId: $by);

        $w = DayReport::waste($this->business, ReportPeriod::make('this_month'));
        $this->assertSame([2000, 10000, 20.0, 12800, ['burnt', 'none']], [$w['goods'][0]['qty'], $w['goods'][0]['made'], $w['goods'][0]['pct'], $w['paisa'], collect($w['reasons'])->keys()->sort()->values()->all()]);
        $this->assertSame($w['paisa'], $this->net('5230'));

        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.bake_days.waste')))->assertSee('পোড়া')->assertSee('বানানোর ২০%')->assertSee('৳১২৮');
        $this->clean($this->get(route('panel.bake_days.print', 'waste')))->assertSee('পোড়া');
        $this->get(route('panel.bake_days.export', 'waste'))->assertOk();
        $entry = StockEntry::query()->withoutGlobalScope('business')->findOrFail(DB::table('bake_day_lines')->value('stock_entry_id'));
        $this->post(route('panel.stock.paper_reverse', $entry), ['reason' => 'Was not burnt'])->assertSessionHas('success');
        $this->assertSame([9000, 6400], [$this->held('sandesh')[0], DayReport::waste($this->business, ReportPeriod::make('this_month'))['paisa']]);
    }

    public function test_pages_in_english_rights_and_another_shop(): void
    {
        $this->ready();
        $this->bake('sandesh', 10);
        $this->bake('sandesh', 1, [], '2027-01-13');
        DayClose::write($this->business, (string) Str::uuid(), '2027-01-14', null, [$this->goods['sandesh'] => ['left' => 9000, 'seen' => 11000, 'way' => 'waste', 'reason' => 'stale']], (string) $this->user->id);
        $this->asMember($this->user, $this->business);

        foreach ([route('panel.bake_days.index'), route('panel.bake_days.index', ['day' => '2027-01-10']), route('panel.bake_days.waste'), route('panel.bake_days.report'), route('panel.bake_days.report', ['item' => $this->goods['sandesh']]), route('panel.bake_days.shelf')] as $url) {
            $this->english($url);
        }

        $this->only(['commerce.bakery.batch.view']);
        $this->withSession(['locale' => 'bn']);
        $this->clean($this->get(route('panel.bake_days.waste')))->assertSee('Sandesh')->assertDontSee('৳');
        $this->clean($this->get(route('panel.bake_days.print', 'waste')))->assertDontSee('৳');
        $this->clean($this->get(route('panel.bake_days.index')))->assertDontSee('name="rows[', false);
        $this->post(route('panel.bake_days.store'), $this->form(['sandesh' => ['left' => '1', 'seen' => '9000', 'way' => 'count']]))->assertForbidden();
        $this->get(route('panel.bake_days.export', 'waste'))->assertForbidden();

        [$other, $shop] = $this->owner('bakery');
        $this->bakeryOn($shop);
        $this->asMember($other, $shop);
        $this->post(route('panel.bake_days.store'), $this->form(['sandesh' => ['left' => '1', 'seen' => '9000', 'way' => 'count']]))->assertSessionHasErrors('rows');
        $this->get(route('panel.bake_days.label', $this->goods['sandesh']))->assertNotFound();
        $this->clean($this->get(route('panel.bake_days.report', ['item' => $this->goods['sandesh']])))->assertDontSee('Sandesh');
        $this->assertSame(1, DB::table('bake_day_lines')->count());
        $this->assertTrue(BakeBook::made($shop)->isEmpty());
    }
}
