<?php

namespace App\Modules\SiteCredits\Tests;

use App\Models\Voucher;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Tests\HardwareSetup;

use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Modules\SiteCredits\Models\SiteSale;
use App\Modules\SiteCredits\Support\SiteBook;
use App\Modules\SiteCredits\Support\SiteException;
use App\Modules\SiteCredits\Support\Sites;
use App\Modules\SiteCredits\Support\SiteSales;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M64.02 Dues by site. Added by hand (batch 38). */
class SiteCreditsTest extends TestCase
{
    use HardwareSetup;
    use RefreshDatabase;

    private BuildGood $cement;

    private BuildGood $brick;

    private function goods(): void
    {
        $this->cement = $this->good('cement', [], ['sell_price' => '500', 'buy_price' => '450']);
        $this->brick = $this->good('brick', [], ['sell_price' => '12000']);
        $this->buy($this->cement, '1000', 'bag', '450');
        $this->buy($this->brick, '50', 'thousand', '10000');
    }

    /** @param array<string, mixed> $data */
    private function site(\App\Modules\Parties\Models\Party $party, string $name, array $data = []): CustomerSite
    {
        return Sites::add($this->business, $data + ['party_id' => (string) $party->id, 'name' => $name], $this->by());
    }

    /** @param list<array{0: BuildGood, 1: string, 2: string}> $lines */
    private function give(CustomerSite $site, array $lines, string $paid = '0', string $day = '2026-12-15', array $more = []): Voucher
    {
        return SiteSales::give($this->business, $site, $more + ['form_key' => (string) Str::uuid(), 'done_on' => $day, 'paid' => $paid, 'payment_account_id' => $this->account('1010'), 'lines' => array_map(fn (array $l) => ['what' => $l[0]->item_id.':'.$this->unit($l[2]), 'qty' => $l[1], 'rate' => null], $lines)], $this->by());
    }

    private function take(CustomerSite $site, string $amount, array $more = []): Voucher
    {
        return SiteSales::take($this->business, $site, $more + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-20', 'amount' => $amount, 'payment_account_id' => $this->account('1010')], $this->by());
    }

    /** What is owed for a site, in paisa. */
    private function left(CustomerSite $site): int
    {
        return SiteBook::figures($this->business, collect([$site]))[(string) $site->id]['left'];
    }

    /** Sites and what is for no site are the whole debt. */
    private function adds(string $partyId): array
    {
        $c = collect(SiteBook::customers($this->business, all: true))->first(fn ($c) => (string) $c['party']->id === $partyId);
        $this->assertSame($this->holds('1100', $partyId), $c['owed']);
        $this->assertSame($c['owed'], $c['none'] + array_sum(array_map(fn ($r) => $r['of']['left'], $c['sites'])));

        return $c;
    }

    public function test_goods_money_and_returns_by_site(): void
    {
        $this->goods();
        $karim = $this->party();
        [$a, $b] = [$this->site($karim, 'মিরপুর ৬ তলা'), $this->site($karim, 'সাভার গুদাম')];
        $one = $this->give($a, [[$this->cement, '100', 'bag'], [$this->brick, '2.5', 'thousand']], '10000'); // 50,000 + 30,000
        $two = $this->give($a, [[$this->cement, '50', 'bag']], day: '2026-12-16'); // 25,000
        $this->give($b, [[$this->brick, '1', 'thousand']]); // 12,000
        $this->assertSame([9500000, 1200000], [$this->left($a), $this->left($b)]);
        $this->assertSame(['50000.00', '12000.00'], [\App\Modules\Ledger\Support\Money::toTaka((int) $one->lines()->where('line_no', 1)->value('amount_paisa')), number_format($one->lines()->where('line_no', 2)->value('rate_paisa') / 100, 2, '.', '')]);

        // Money for a site goes to its oldest sale, never to the other site.
        $paid = $this->take($a, '80000');
        $this->assertSame([[(string) $one->id, 7000000], [(string) $two->id, 1000000]], array_map(fn ($x) => [$x['voucher_id'], $x['amount_paisa']], $paid->metaValue('allocations')));
        $this->assertSame([1500000, 1200000], [$this->left($a), $this->left($b)]);

        // Ten bags come back, off what is owed.
        $line = $two->lines()->where('line_kind', 'item')->firstOrFail();
        SalesService::createReturn($this->business, $two, ['voucher_date' => '2026-12-21', 'return_reason' => 'unsold', 'notes' => 'বেঁচে গেছে', 'lines' => [(string) $line->id => ['qty' => '10', 'stock_location_id' => $this->store()]], 'refunds' => []], $this->by());
        $of = SiteBook::figures($this->business, collect([$a]))[(string) $a->id];
        $this->assertSame([10500000, 500000, 10000000, 9000000, 1000000], [$of['given'], $of['back'], $of['goods'], $of['paid'], $of['left']]);
        $goods = SiteBook::goods($this->business, (string) $a->id);
        $this->assertSame(['২ হাজার ৫০০ পিস', '১৪০ বস্তা'], [collect($goods['items'])->firstWhere('name', 'ইট')['said'], collect($goods['items'])->firstWhere('name', 'সিমেন্ট')['said']]);

        // A sale and money of the common pages are for no site.
        $loose = $this->sell([[$this->cement, '10', 'bag', '500']], $karim, '0', '2026-12-18');
        SalesService::createCollection($this->business, ['party_id' => (string) $karim->id, 'voucher_date' => '2026-12-22', 'payments' => [['account_id' => $this->account('1010'), 'amount' => '2000']], 'allocate' => false], $this->by());
        $c = $this->adds((string) $karim->id);
        $this->assertSame([300000, '2026-12-15'], [$c['none'], $c['oldest']]);
        SiteSales::tie($this->business, $b, [(string) $loose->id], $this->by());
        $this->assertSame([1700000, -200000], [$this->left($b), $this->adds((string) $karim->id)['none']]);
        [$free] = SiteSales::loose($this->business, (string) $karim->id);
        $this->assertSame(200000, SiteSales::assign($this->business, $b, (string) $free['voucher']->id));
        $this->assertSame([1500000, 0], [$this->left($b), $this->adds((string) $karim->id)['none']]);
        $this->assertSame([], SiteSales::loose($this->business, (string) $karim->id));

        // The statement ends where the figures are, and a payment taken back opens the dues again.
        $rows = SiteBook::statement($this->business, $a);
        $this->assertSame([1000000, 5], [end($rows)['left'], count($rows)]);
        SalesService::reverseCollection($paid, 'ভুল লেখা হয়েছিল', $this->by());
        $this->assertSame(9000000, $this->left($a));
        $this->adds((string) $karim->id);
        $this->balanced();
    }

    public function test_the_months_agree_with_the_books(): void
    {
        $this->goods();
        $karim = $this->party();
        [$a, $b] = [$this->site($karim, 'এক'), $this->site($this->party('নাজমা'), 'দুই')];
        $this->give($a, [[$this->cement, '100', 'bag']], '10000', '2026-11-20');
        $this->give($b, [[$this->cement, '10', 'bag']], '5000', '2026-12-02');
        $this->take($a, '25000');
        $m = SiteBook::months($this->business, '2026-11-01', '2026-12-31');
        $this->assertSame([5500000, 0, 4000000], [$m['given'], $m['back'], $m['cash']]);
        $this->assertSame(['2026-12', '2026-12', '2026-11'], array_column($m['rows'], 'month'));
        $this->assertSame((int) Voucher::query()->where('voucher_type', 'sale')->sum('total_paisa'), $m['given']);
        // Goods less money is what is owed.
        $this->assertSame($this->holds('1100'), $m['given'] - $m['back'] - $m['cash']);
        $this->assertSame(500000, SiteBook::months($this->business, '2026-12-01', '2026-12-31', (string) $b->party_id)['cash']);
    }

    public function test_limits_of_the_customer_and_of_the_site(): void
    {
        $this->goods();
        $karim = $this->party(limit: '60000');
        $site = $this->site($karim, 'মিরপুর', ['limit' => '30000']);
        $this->give($site, [[$this->cement, '60', 'bag']]);

        try {
            $this->give($site, [[$this->cement, '1', 'bag']]);
            $this->fail('over');
        } catch (VoucherException $e) {
            $this->assertSame(['site_limit', 'over'], [$e->codeKey, $e->field()]);
        }

        $this->assertSame(1, SiteSale::query()->count());
        $this->assertSame('940.000', $this->here($this->cement));
        // Paid at once there is no new due; and knowingly it goes.
        $this->give($site, [[$this->cement, '1', 'bag']], '500');
        $this->give($site, [[$this->cement, '10', 'bag']], more: ['over' => 'কাজ থেমে যাবে']);
        $this->assertSame(3500000, $this->left($site));
        // The limit of the customer comes first: 35,000 + 30,000 is over 60,000.
        $this->expectException(SalesException::class);
        $this->give($site, [[$this->cement, '60', 'bag']], more: ['over' => 'কাজ থেমে যাবে']);
    }

    public function test_a_form_sent_twice_and_refusals(): void
    {
        $this->goods();
        $karim = $this->party();
        $site = $this->site($karim, 'মিরপুর');
        $key = (string) Str::uuid();
        $first = $this->give($site, [[$this->cement, '10', 'bag']], more: ['form_key' => $key]);
        $this->assertSame((string) $first->id, (string) $this->give($site, [[$this->cement, '10', 'bag']], more: ['form_key' => $key])->id);
        $this->assertSame((string) $this->take($site, '1000', ['form_key' => $key])->id, (string) $this->take($site, '1000', ['form_key' => $key])->id);
        $this->assertSame(400000, $this->left($site));
        $other = $this->site($this->party('নাজমা'), 'বাড়ি');
        $loose = $this->sell([[$this->cement, '1', 'bag', '500']], $karim);

        foreach (['more' => fn () => $this->take($site, '4000.01'), 'nothing' => fn () => $this->take($other, '10'), 'sales' => fn () => SiteSales::tie($this->business, $other, [(string) $loose->id], $this->by()), 'name_taken' => fn () => $this->site($karim, 'মিরপুর'), 'has_sales' => fn () => Sites::remove($this->business, $site), 'owes' => fn () => Sites::close($this->business, $site, null)] as $why => $do) {
            try {
                $do();
                $this->fail($why);
            } catch (SiteException $e) {
                $this->assertSame($why, $e->reason);
            }
        }

        Sites::close($this->business, $site, 'কাজ শেষ, পরে দেবে');
        $this->assertFalse($site->fresh()->isOpen());
        $this->assertSame(400000, collect(SiteBook::customers($this->business))->first(fn ($c) => (string) $c['party']->id === (string) $karim->id)['sites'][0]['of']['left']); // still on the list
        // A sale of one site cannot be put to a second one.
        SiteSales::tie($this->business, $two = $this->site($karim, 'দুই'), [(string) $loose->id], $this->by());
        $this->expectException(SiteException::class);
        SiteSales::tie($this->business, $two, [(string) $loose->id], $this->by());
    }

    public function test_the_common_sale_form_and_a_sale_taken_back(): void
    {
        $this->goods();
        $karim = $this->party();
        $site = $this->site($karim, 'মিরপুর', ['limit' => '1000']);
        $this->get(route('panel.sales.create'))->assertOk()->assertSee('name="site_id"', false)->assertSee('মিরপুর');
        $form = ['voucher_date' => '2026-12-26', 'party_id' => (string) $karim->id, 'site_id' => (string) $site->id, 'items' => [['item_id' => (string) $this->cement->item_id, 'unit_id' => $this->unit('bag'), 'qty' => '৪', 'rate' => '500', 'stock_location_id' => $this->store()]]];
        $this->post(route('panel.sales.store'), $form)->assertSessionHasErrors('over');
        $this->post(route('panel.sales.store'), $form + ['site_over' => 'চেনা মানুষ'])->assertSessionHasNoErrors();
        $sale = Voucher::query()->where('voucher_type', 'sale')->firstOrFail();
        $this->assertSame((string) $site->id, (string) SiteSales::siteOf((string) $sale->id)?->id);
        $this->get(route('panel.sales.show', $sale))->assertOk()->assertSee('মিরপুর');
        // Another person's site, or a site of nobody.
        $this->post(route('panel.sales.store'), ['party_id' => (string) $this->party('নাজমা')->id] + $form)->assertSessionHasErrors('site_id');
        $this->post(route('panel.sales.store'), ['site_id' => (string) Str::uuid()] + $form)->assertSessionHasErrors('site_id');
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'sale')->count());
        SalesService::reverseSale($sale, 'ভুল লেখা হয়েছিল', $this->by());
        $this->assertSame(0, $this->left($site));
        $this->assertSame([], SiteBook::statement($this->business, $site));
    }

    public function test_the_pages_with_bangla_digits_and_in_english(): void
    {
        $this->english(route('panel.site_credits.index'));
        $this->goods();
        $this->cement->item->forceFill(['name' => 'Cement', 'name_en' => 'Cement'])->save();
        $this->brick->item->forceFill(['name' => 'Bricks', 'name_en' => 'Bricks'])->save();
        $this->post(route('panel.customer_sites.store'), ['party_name' => 'Demo Builder', 'party_mobile' => '০১৭১১২২৩৩৪৪', 'name' => 'Demo house', 'place' => 'Lane 7 of a demo town', 'receiver_name' => 'Demo guard', 'limit' => '৫০,০০০'])->assertSessionHasNoErrors()->assertRedirect();
        $site = CustomerSite::query()->firstOrFail();
        $this->assertSame([5000000, 'Lane 7 of a demo town'], [$site->limit_paisa, $site->place]);
        $this->assertStringNotContainsString('Lane', (string) DB::table('customer_sites')->value('place'));
        $this->assertSame(0, DB::table('audit_logs')->where(fn ($q) => $q->whereRaw('meta::text like ?', ['%Lane%'])->orWhereRaw('changes::text like ?', ['%Lane%'])->orWhere('summary', 'like', '%Lane%'))->count());
        $this->post(route('panel.site_credits.give.store', $site), ['form_key' => (string) Str::uuid(), 'done_on' => '২০২৬-১২-২৪', 'lines' => [['what' => $this->cement->item_id.':'.$this->unit('bag'), 'qty' => '২০', 'rate' => ''], ['what' => $this->brick->item_id.':'.$this->unit('piece'), 'qty' => '৫০০', 'rate' => '১২.৫'], ['what' => '', 'qty' => '']], 'paid' => '', 'payment_account_id' => $this->account('1010')])->assertSessionHasNoErrors()->assertRedirect(route('panel.site_credits.show', $site));
        $this->assertSame(1625000, $this->left($site));
        $this->post(route('panel.site_credits.take', $site), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-26', 'amount' => '৬,২৫০', 'payment_account_id' => $this->account('1010')])->assertSessionHasNoErrors();
        $this->assertSame(1000000, $this->left($site));
        $this->sell([[$this->cement, '2', 'bag', '500']], $site->party);
        SalesService::createCollection($this->business, ['party_id' => (string) $site->party_id, 'voucher_date' => '2026-12-26', 'payments' => [['account_id' => $this->account('1010'), 'amount' => '100']], 'allocate' => false], $this->by());

        foreach ([route('panel.site_credits.index'), route('panel.site_credits.show', $site), route('panel.site_credits.customer', $site->party_id), route('panel.site_credits.give', $site), route('panel.customer_sites.create'), route('panel.customer_sites.edit', $site), route('panel.site_credits.report'), route('panel.site_credits.index', ['export' => 'pdf']), route('panel.site_credits.show', [$site, 'export' => 'pdf']), route('panel.site_credits.customer', [$site->party_id, 'export' => 'pdf']), route('panel.site_credits.report', ['export' => 'pdf'])] as $url) {
            $this->english($url);
        }

        // The mobile of the customer is on none of the pages of the sites.
        foreach ([route('panel.site_credits.index'), route('panel.site_credits.show', $site), route('panel.site_credits.customer', $site->party_id), route('panel.site_credits.show', [$site, 'export' => 'csv'])] as $url) {
            $this->get($url)->assertOk()->assertDontSee('1711223344');
        }

        $this->post(route('panel.customer_sites.close', $site), [])->assertSessionHasErrors('word');
        $this->post(route('panel.customer_sites.close', $site), ['word' => 'Done'])->assertSessionHasNoErrors();
        $this->get(route('panel.site_credits.show', $site))->assertOk();
        $this->post(route('panel.customer_sites.reopen', $site))->assertSessionHasNoErrors();
    }

    public function test_who_may_and_of_whom(): void
    {
        $this->goods();
        $site = $this->site($this->party(), 'মিরপুর');
        $this->give($site, [[$this->cement, '1', 'bag']]);
        $this->only(['core.sales.sale.view', 'core.sales.sale.create']);
        $this->get(route('panel.site_credits.index'))->assertForbidden();
        $this->get(route('panel.sales.create'))->assertOk()->assertDontSee('name="site_id"', false);
        $this->only(['commerce.hardware.site.view']);
        $this->get(route('panel.site_credits.show', $site))->assertOk();
        $this->get(route('panel.site_credits.give', $site))->assertForbidden();
        $this->post(route('panel.customer_sites.store'), [])->assertForbidden();
        $this->post(route('panel.site_credits.take', $site), [])->assertForbidden();
        $this->owner('hardware');
        $this->hardwareOn(\App\Support\Access\CurrentBusiness::get());
        $this->get(route('panel.site_credits.show', $site))->assertNotFound();
        $this->get(route('panel.site_credits.customer', $site->party_id))->assertNotFound();
        $this->post(route('panel.site_credits.tie'), ['site_id' => (string) $site->id, 'sales' => [(string) Str::uuid()]])->assertNotFound();
    }

    /** The form for goods to a site needs no buying price, so its page source has none. */
    public function test_the_page_of_giving_goods_has_no_buying_price(): void
    {
        $this->goods();
        $this->cement->item->forceFill(['buy_price' => '437.25'])->save();
        $site = $this->site($this->party(), 'মিরপুর');
        $this->only(['commerce.hardware.site.view', 'commerce.hardware.site.manage', 'core.sales.sale.view', 'core.sales.sale.create']);
        $this->get(route('panel.site_credits.give', $site))->assertOk()->assertSee('data-prices', false)->assertDontSee('437.25', false);
    }

    public function test_names_and_places_go_with_the_account(): void
    {
        $site = $this->site($this->party(), 'মিরপুর', ['place' => 'কোথাও', 'receiver_name' => 'সোহেল']);
        Sites::forget($this->by());
        $this->assertSame('মিরপুর', $site->fresh()->name);
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        Sites::forget($this->by());
        $this->assertSame([null, null], [$site->fresh()->place, $site->fresh()->receiver_name]);
        $this->assertStringStartsWith('-', $site->fresh()->name);
    }
}
