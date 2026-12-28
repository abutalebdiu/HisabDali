<?php

namespace App\Modules\BuildQuotes\Tests;

use App\Models\Voucher;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Tests\HardwareSetup;
use App\Modules\BuildQuotes\Models\BuildQuote;
use App\Modules\BuildQuotes\Support\QuoteBook;
use App\Modules\BuildQuotes\Support\QuoteException;
use App\Modules\BuildQuotes\Support\Quotes;
use App\Modules\Challans\Support\ChallanException;
use App\Modules\Challans\Support\Challans;
use App\Modules\PriceChanges\Support\PriceChanges;
use App\Modules\PriceLists\Support\PriceLists;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationInvoicer;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Modules\SiteCredits\Support\SiteBook;
use App\Modules\SiteCredits\Support\Sites;
use App\Modules\SiteDeliveries\Support\Deliveries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M64.05 Quotations for big orders. Added by hand (batch 39). */
class BuildQuotesTest extends TestCase
{
    use HardwareSetup;
    use RefreshDatabase;

    private BuildGood $rod;

    private BuildGood $cement;

    private BuildGood $brick;

    private CustomerSite $site;

    protected function goods(): void
    {
        $this->rod = $this->good('rod', ['size' => '12', 'brand' => 'Demo Steel'], ['name' => 'Rod 12', 'sell_price' => '92000', 'buy_price' => '88000']);
        $this->cement = $this->good('cement', ['brand' => 'Demo Cement'], ['name' => 'Cement', 'sell_price' => '530', 'buy_price' => '500']);
        $this->brick = $this->good('brick', [], ['name' => 'Brick', 'sell_price' => '12500']);
        $this->buy($this->rod, '3', 'ton', '88000');
        $this->buy($this->cement, '400', 'bag', '500');
        $this->site = Sites::add($this->business, ['party_id' => (string) $this->party('Karim')->id, 'name' => 'Mirpur house'], $this->by());
    }

    private function what(BuildGood $good, string $unit): string
    {
        return $good->item_id.':'.$this->unit($unit);
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function data(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'site_id' => (string) $this->site->id, 'work' => '6-storey building', 'hold_days' => 7, 'carrying' => 'with_us', 'hire' => '6000', 'reprice' => true, 'loading' => 'We load',
            'lines' => [['what' => $this->what($this->rod, 'ton'), 'qty' => '5', 'rate' => null, 'discount' => '2000'], ['what' => $this->what($this->cement, 'bag'), 'qty' => '100', 'rate' => '495', 'discount' => null]]];
    }

    private function quote(array $more = []): BuildQuote
    {
        return Quotes::save($this->business, null, $this->data($more), $this->by());
    }

    private function newPrice(BuildGood $good, string $unit, string $sell, ?string $buy = null): void
    {
        PriceChanges::save($this->business, null, ['form_key' => (string) Str::uuid(), 'brand' => 'Demo Steel', 'holds_from' => PriceChanges::today(), 'lines' => [(string) $good->item_id => ['unit' => $this->unit($unit), 'new_sell' => $sell, 'new_buy' => $buy]]], true, $this->by());
    }

    public function test_the_quotation_is_an_ordinary_one_with_what_was_agreed(): void
    {
        $this->goods();
        $row = $this->quote();
        $q = $row->quotation;
        // 5 t at today's 92,000 less 2,000, 100 bags at 495, the hire.
        $this->assertSame([51350000, 200000], [(int) $q->total_paisa, (int) $q->discount_paisa]);
        $this->assertSame(['2027-01-02', (string) $this->site->party_id, 'draft'], [$q->valid_until->toDateString(), (string) $q->party_id, $q->status]);
        $this->assertStringContainsString('6-storey building', $q->terms);
        $this->assertStringContainsString('৭ দিন ধরা থাকবে', $q->terms);
        $this->assertStringContainsString('We load', $q->terms);

        $f = QuoteBook::figures($this->business, $q);
        $this->assertSame([3000, true], [$f['rows'][0]['have'], $f['rows'][0]['short']]); // 3 of 5 tons
        $this->assertFalse($f['rows'][1]['short']);
        $this->assertSame([600000, 1800000, false], [$f['hire'], $f['rows'][0]['earn'], $f['rows'][0]['below']]); // 5 × 4,000 less 2,000
        $this->assertSame([-50000, true, 1], [$f['rows'][1]['earn'], $f['rows'][1]['below'], $f['below']]);
        $this->assertSame(['রড ৫ টন', 'সিমেন্ট ১০০ বস্তা'], array_map(fn ($k) => $k['kind'].' '.$k['qty'], $f['kinds']));
        // One form is kept once.
        $data = $this->data();
        $this->assertTrue(Quotes::save($this->business, null, $data, $this->by())->is(Quotes::save($this->business, null, $data, $this->by())));
    }

    public function test_changing_keeps_the_day_and_the_hire_stands_once(): void
    {
        $this->goods();
        $row = $this->quote();
        $this->clockAt('2026-12-28 12:00');
        Quotes::save($this->business, $row, $this->data(['hold_days' => 10, 'hire' => '7000', 'site_id' => null, 'party_id' => (string) $this->party('Other')->id]), $this->by());
        $q = $row->refresh()->quotation;
        $this->assertSame([3, '2026-12-26', '2027-01-05', null], [$q->lines()->count(), $q->quote_date->toDateString(), $q->valid_until->toDateString(), $row->customer_site_id]);
        // Back in the form the hire is not one of the goods.
        $this->clean($this->get(route('panel.build_quotes.edit', $row->id)))->assertSee('value="৭০০০"', false)->assertSee('value="৪৯৫"', false);
        Quotations::accept($q, $this->by());
        $this->get(route('panel.build_quotes.edit', $row->id))->assertRedirect(route('panel.build_quotes.show', $row->id));
    }

    public function test_a_new_one_after_the_company_changed_its_price(): void
    {
        $this->goods();
        $row = $this->quote();
        Quotations::markSent($row->quotation, 'print', $this->by());
        $id = (string) $row->quotation_id;
        $this->assertSame([], QuoteBook::changedItems($this->business, [$id]));
        $this->clockAt('2026-12-27 12:00');
        $this->newPrice($this->rod, 'ton', '95005');
        $this->assertSame([$id => [(string) $this->rod->item_id]], QuoteBook::changedItems($this->business, [$id]));
        $this->clean($this->get(route('panel.build_quotes.show', $row->id)))->assertSee(route('panel.build_quotes.renew', $row->id));
        $this->get(route('panel.build_quotes.index'))->assertOk()->assertSee('১টা মালের দাম বদলেছে');

        $this->post(route('panel.build_quotes.renew', $row->id))->assertRedirect();
        $new = BuildQuote::query()->where('before_id', $row->id)->with('quotation')->firstOrFail();
        $this->assertSame([[9500500, 49500, 600000], 200000, '2027-01-03', (string) $this->site->id], [$new->quotation->lines()->pluck('rate_paisa')->all(), (int) $new->quotation->discount_paisa, $new->quotation->valid_until->toDateString(), (string) $new->customer_site_id]);
        // The old one is set aside with its prices.
        $old = $row->quotation->refresh();
        $this->assertSame([Quotation::CANCELLED, 9200000], [$old->status, (int) $old->lines()->first()->rate_paisa]);
        $this->assertStringContainsString($new->quotation->number, $old->status_reason);
        $this->assertTrue(Quotes::renew($this->business, $row, $this->by())->is($new));
        $this->assertSame([1, 0, 2], [QuoteBook::list($this->business, 'open')->count(), QuoteBook::list($this->business, 'lost')->count(), QuoteBook::list($this->business, 'all')->count()]);
        try {
            Quotes::renew($this->business, $new, $this->by());
            $this->fail();
        } catch (QuoteException $e) {
            $this->assertSame('not_changed', $e->reason);
        }

        // Once the customer agreed, the price stands.
        Quotations::accept($new->quotation, $this->by());
        $this->clockAt('2026-12-28 12:00');
        $this->newPrice($this->rod, 'ton', '96000');
        $this->get(route('panel.build_quotes.show', $new->id))->assertOk()->assertDontSee(route('panel.build_quotes.renew', $new->id));
        $this->expectException(QuoteException::class);
        Quotes::renew($this->business, $new, $this->by());
    }

    public function test_the_bill_goes_to_the_site_and_the_goods_by_parts(): void
    {
        $this->goods();
        $row = $this->quote();
        $q = Quotations::order($this->business, $row->quotation, $this->by());
        [$rod, $cement, $hire] = $q->lines()->get()->all();
        $bill = fn (array $lines, array $more = []) => QuotationInvoicer::invoice($this->business, $q, $more + ['voucher_date' => '2026-12-26', 'lines' => array_map(fn (string $n) => ['qty' => $n, 'stock_location_id' => $this->store()], $lines)], $this->by());
        $first = $bill([$rod->id => '2', $cement->id => '40', $hire->id => '1']);
        $this->assertSame((int) $first->total_paisa, SiteBook::figures($this->business, collect([$this->site]))[(string) $this->site->id]['left']);
        $this->balanced();

        // The delivery knows sale and site; the hire is not one of the goods.
        $this->get(route('panel.build_quotes.show', $row->id))->assertOk()->assertSee(route('panel.site_deliveries.create', ['sale' => $first->id]));
        $this->get(route('panel.site_deliveries.create', ['sale' => $first->id]))->assertOk()->assertSee('Mirpur house');
        $line = SalesBook::lines($first, 'item')->firstWhere('item_id', $this->rod->item_id);
        $d = Deliveries::create($this->business, (string) $first->id, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-26', 'lines' => [(string) $line->id => '1.5']], $this->by());
        $of = fn () => collect(QuoteBook::progress($this->business, $q->refresh()))->firstWhere('name', 'Rod 12');
        $this->assertSame(['৫ টন', '২ টন', '৫ টন', false], [$of()['ordered'], $of()['billed'], $of()['left'], $of()['done']]);
        Deliveries::arrive($this->business, $d->load('challan'), 'Guard', null, $this->by());
        $this->assertSame(['১ টন ৫০০ কেজি', '৩ টন ৫০০ কেজি'], [$of()['sent'], $of()['left']]);
        $this->assertSame(Quotation::PART_INVOICED, $q->refresh()->status);
        // Goods go bill by bill or by the order, never both.
        try {
            Challans::create($this->business, 'order', (string) $q->id, ['challan_date' => '2026-12-26', 'delivered_to_name' => 'Guard', 'lines' => [(string) $rod->id => '1']], $this->by());
            $this->fail();
        } catch (ChallanException $e) {
            $this->assertSame('order_by_bills', $e->reason);
        }
        Deliveries::cancel($this->business, $d->refresh(), 'Wrong truck', $this->by());
        Challans::create($this->business, 'order', (string) $q->id, ['challan_date' => '2026-12-26', 'delivered_to_name' => 'Guard', 'lines' => [(string) $rod->id => '1']], $this->by());
        $this->expectException(ChallanException::class);
        Deliveries::create($this->business, (string) $first->id, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-26', 'lines' => [(string) $line->id => '1']], $this->by());
    }

    /** An ordinary quotation of the same shop stays as it was: no site, no word about the discount, challans from the order only. */
    public function test_an_ordinary_quotation_is_as_before(): void
    {
        $this->goods();
        $q = Quotations::save($this->business, null, ['doc_kind' => 'quotation', 'party_id' => $this->site->party_id, 'quote_date' => '2026-12-26', 'valid_until' => '2027-01-02', 'items' => [['item_id' => (string) $this->cement->item_id, 'unit_id' => $this->unit('bag'), 'qty' => '10', 'rate' => '530']]], $this->by());
        $q = Quotations::order($this->business, $q, $this->by());
        $line = $q->lines()->first();
        $sale = QuotationInvoicer::invoice($this->business, $q, ['voucher_date' => '2026-12-26', 'site_over' => 'He pays', 'lines' => [$line->id => ['qty' => '4', 'stock_location_id' => $this->store()]]], $this->by());
        $this->assertSame([null, null, null], [$sale->metaValue('site_id'), $sale->metaValue('site_over'), $sale->metaValue('discount_by')]);
        $this->assertSame(0, DB::table('site_sales')->count());
        $this->get(route('panel.quotations.show', $q))->assertOk()->assertDontSee(__('build_quotes.back'));
        $this->get(route('panel.quotations.invoice', $q))->assertOk()->assertDontSee('site_over');

        $of = SalesBook::lines($sale, 'item')->first();
        $data = ['challan_date' => '2026-12-26', 'delivered_to_name' => 'Guard'];
        try {
            Challans::create($this->business, 'sale', (string) $sale->id, $data + ['lines' => [(string) $of->id => '1']], $this->by());
            $this->fail();
        } catch (ChallanException $e) {
            $this->assertSame('sale_from_order', $e->reason);
        }
        Challans::create($this->business, 'order', (string) $q->id, $data + ['lines' => [(string) $line->id => '6']], $this->by());
        $other = Quotations::order($this->business, Quotations::save($this->business, null, ['doc_kind' => 'quotation', 'party_id' => $this->site->party_id, 'quote_date' => '2026-12-26', 'valid_until' => '2027-01-02', 'items' => [['item_id' => (string) $this->cement->item_id, 'unit_id' => $this->unit('bag'), 'qty' => '10', 'rate' => '530']]], $this->by()), $this->by());
        Quotations::cancel($other, 'He bought elsewhere', $this->by());
        $this->assertSame(Quotation::CANCELLED, $other->refresh()->status);
    }

    /** A challan of a bill locks the order before the bill, as taking the bill back does: two people at once do not wait for each other for ever. */
    public function test_a_challan_locks_the_order_first(): void
    {
        $this->goods();
        $q = Quotations::order($this->business, $this->quote()->quotation, $this->by());
        $line = $q->lines()->first();
        $sale = QuotationInvoicer::invoice($this->business, $q, ['voucher_date' => '2026-12-26', 'lines' => [$line->id => ['qty' => '1', 'stock_location_id' => $this->store()]]], $this->by());
        $locked = [];
        DB::listen(function ($query) use (&$locked) {
            str_contains($query->sql, 'for update') && $locked[] = str_contains($query->sql, '"quotations"') ? 'order' : (str_contains($query->sql, '"vouchers"') ? 'bill' : 'other');
        });
        Challans::create($this->business, 'sale', (string) $sale->id, ['challan_date' => '2026-12-26', 'delivered_to_name' => 'Guard', 'lines' => [(string) SalesBook::lines($sale, 'item')->first()->id => '1']], $this->by());
        $this->assertSame(['order', 'bill'], array_slice($locked, 0, 2));
    }

    public function test_the_limit_of_the_site_is_passed_only_with_a_word(): void
    {
        $this->goods();
        $this->site->forceFill(['limit_paisa' => 100000])->save();
        $row = $this->quote();
        $q = $row->quotation;
        $this->clean($this->get(route('panel.quotations.invoice', $q)))->assertSee('Mirpur house')->assertDontSee('name="site_over"', false);
        $url = route('panel.quotations.invoice', $q);
        $form = ['voucher_date' => '2026-12-26', 'lines' => [(string) $q->lines()->first()->id => ['qty' => '১', 'stock_location_id' => $this->store()]]];
        $this->from($url)->post(route('panel.quotations.invoice_store', $q), $form)->assertRedirect($url)->assertSessionHasErrors('over');
        $this->followingRedirects()->from($url)->post(route('panel.quotations.invoice_store', $q), $form)->assertOk()->assertSee('name="site_over"', false);
        $this->followRedirects = false;
        $this->from($url)->post(route('panel.quotations.invoice_store', $q), $form + ['site_over' => 'He pays on Sunday'])->assertRedirect(route('panel.sales.show', Voucher::query()->where('voucher_type', 'sale')->value('id')));
        $this->assertSame(1, DB::table('site_sales')->where('customer_site_id', $this->site->id)->count());
    }

    public function test_the_price_of_the_list_and_the_customers_own_come_first(): void
    {
        $this->goods();
        $list = fn (string $name, string $kind, bool $default, string $rate) => tap(PriceLists::save($this->business, null, ['name' => $name, 'kind' => $kind, 'is_default' => $default, 'active' => true], $this->by()), fn ($l) => PriceLists::saveLines($this->business, $l, [['item_id' => (string) $this->rod->item_id, 'unit_id' => $this->unit('ton'), 'rate' => $rate]], $this->by()));
        $list('Retail', 'retail', true, '91500');
        $rate = fn (array $more = []) => (int) $this->quote($more)->quotation->lines()->first()->rate_paisa;
        $this->assertSame(9150000, $rate());
        $this->assertStringContainsString('91500.00', (string) $this->get(route('panel.build_quotes.create'))->getContent());
        PriceLists::addParty($this->business, $list('Karim', 'special', false, '90000'), (string) $this->site->party_id, $this->by());
        $this->assertSame([9000000, 9150000], [$rate(), $rate(['site_id' => null, 'prospect_name' => 'New man'])]);
    }

    public function test_refusals(): void
    {
        $this->goods();
        $other = $this->party('Other');
        foreach (['site_party' => ['party_id' => (string) $other->id], 'site' => ['site_id' => (string) Str::uuid()]] as $why => $more) {
            try {
                $this->quote($more);
                $this->fail($why);
            } catch (QuoteException $e) {
                $this->assertSame($why, $e->reason);
            }
        }
        // The most a person may give off holds here too.
        $this->business->forceFill(['settings' => ['discount_limits' => ['data_entry' => 1]] + (array) $this->business->settings])->save();
        $this->only(['core.sales.quotation.create', 'core.sales.quotation.view']);
        $staff = (string) auth()->id();
        try {
            Quotes::save($this->business->refresh(), null, $this->data(['lines' => [['what' => $this->what($this->cement, 'bag'), 'qty' => '10', 'rate' => null, 'discount' => '5000']]]), $staff);
            $this->fail();
        } catch (SalesException $e) {
            $this->assertStringContainsString('discount_over_limit', $e->reason);
        }
        $this->assertSame([0, 0], [BuildQuote::query()->count(), Quotation::query()->count()]);
    }

    public function test_the_form_with_bangla_digits_and_errors_under_the_line(): void
    {
        $this->goods();
        $url = route('panel.build_quotes.create');
        $page = $this->clean($this->get($url));
        $page->assertSee('আছে ৩')->assertDontSee('+88017')->assertDontSee('88000');
        $line = ['what' => $this->what($this->rod, 'ton'), 'qty' => '২.৫', 'rate' => '৯১,০০০', 'discount' => ''];
        $form = ['form_key' => (string) Str::uuid(), 'prospect_name' => 'New man', 'prospect_mobile' => '০১৭১১২২৩৩৪৪', 'work' => 'Shop', 'hold_days' => '৫', 'carrying' => 'own', 'hire' => '৫০০', 'reprice' => '0', 'lines' => [['what' => '', 'qty' => ''], $line]];
        $this->from($url)->post(route('panel.build_quotes.store'), ['act' => 'more'] + $form)->assertRedirect($url);
        $this->get($url)->assertSee('lines[13][qty]', false)->assertDontSee('lines[14][qty]', false)->assertSee('value="New man"', false);
        $this->from($url)->post(route('panel.build_quotes.store'), ['lines' => [$line, ['discount' => '৯,০০,০০০'] + $line]] + $form)->assertRedirect($url)->assertSessionHasErrors('lines.1.discount');
        $this->from($url)->post(route('panel.build_quotes.store'), ['prospect_name' => ''] + $form)->assertSessionHasErrors('party_id');
        $this->from($url)->post(route('panel.build_quotes.store'), ['hold_days' => '0', 'carrying' => ['x'], 'lines' => 'x'] + $form)->assertSessionHasErrors(['hold_days', 'carrying', 'lines']);
        $this->assertSame(0, Quotation::query()->count());

        $this->from($url)->post(route('panel.build_quotes.store'), $form)->assertSessionHasNoErrors();
        $row = BuildQuote::query()->firstOrFail();
        // His own vehicle: no hire on the quotation.
        $this->assertSame([1, 22750000, false, '2026-12-31'], [$row->quotation->lines()->count(), (int) $row->quotation->total_paisa, $row->reprice, $row->quotation->valid_until->toDateString()]);
        $this->clean($this->get(route('panel.build_quotes.show', $row->id)))->assertSee('Shop')->assertDontSee('1711223344')->assertDontSee('১৭১১২২৩৩৪৪');
    }

    public function test_lists_report_pages_and_export(): void
    {
        $this->goods();
        $say = fn (string $name) => $this->quote(['site_id' => null, 'prospect_name' => $name, 'work' => $name.' work']);
        [$open, $won, $lost] = [$say('Abir'), $say('Babul'), $say('Chan')];
        Quotations::accept($won->quotation, $this->by());
        Quotations::reject($lost->quotation, 'Too dear', $this->by());
        $p = QuoteBook::period($this->business, '2026-12-01', '2026-12-31');
        $sum = (int) $won->quotation->total_paisa;
        $this->assertSame([3, 3 * $sum, 1, $sum, 1, $sum], [$p['given'], $p['given_sum'], $p['won'], $p['won_sum'], $p['lost'], $p['lost_sum']]);
        $this->assertSame([1, 0, 1, 1], array_map(fn ($s) => QuoteBook::list($this->business, $s)->count(), ['open', 'soon', 'won', 'lost']));

        foreach ([route('panel.build_quotes.index'), route('panel.build_quotes.index', ['show' => 'lost']), route('panel.build_quotes.create'), route('panel.build_quotes.show', $open->id), route('panel.build_quotes.edit', $open->id), route('panel.build_quotes.report')] as $url) {
            $this->clean($this->withSession(['locale' => 'bn'])->get($url));
            $this->english($url);
        }
        $this->get(route('panel.build_quotes.index', ['show' => 'lost', 'q' => 'chan']))->assertSee('Too dear');
        $this->assertStringContainsString('Too dear', (string) $this->get(route('panel.build_quotes.report', ['export' => 'csv']))->assertOk()->getContent());
        $this->get(route('panel.quotations.show', $open->quotation_id))->assertOk()->assertSee(route('panel.build_quotes.show', $open->id));

        // Past its day it is over; two days before that it is among those soon over.
        $this->clockAt('2027-01-01 12:00');
        $this->get(route('panel.build_quotes.index', ['show' => 'soon']))->assertOk()->assertSee('Abir work');
        $this->clockAt('2027-01-04 12:00');
        $this->get(route('panel.build_quotes.index', ['show' => 'lost']))->assertOk()->assertSee('Abir work');
    }

    public function test_who_may_see_and_do_what(): void
    {
        $this->goods();
        $row = $this->quote();
        $this->only(['core.sales.quotation.view']);
        $page = $this->clean($this->get(route('panel.build_quotes.show', $row->id)));
        $page->assertSee('Rod 12')->assertDontSee('কেনা দাম')->assertDontSee(route('panel.quotations.accept', $row->quotation_id))->assertDontSee(route('panel.site_credits.show', $this->site->id));
        $this->get(route('panel.build_quotes.create'))->assertForbidden();
        $this->get(route('panel.build_quotes.edit', $row->id))->assertForbidden();
        $this->post(route('panel.build_quotes.renew', $row->id))->assertForbidden();
        $this->only([]);
        $this->get(route('panel.build_quotes.index'))->assertForbidden();

        $this->signInOwner('hardware');
        $this->get(route('panel.build_quotes.show', $row->id))->assertNotFound();
        $this->get(route('panel.build_quotes.edit', $row->id))->assertNotFound();
    }

    public function test_a_closed_business_forgets_the_words(): void
    {
        $this->goods();
        $row = $this->quote();
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        Quotes::forget($this->by());
        $this->assertSame([null, null], [$row->refresh()->work, $row->loading]);
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());
    }
}
