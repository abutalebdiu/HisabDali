<?php

namespace App\Modules\SiteDeliveries\Tests;

use App\Models\Voucher;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Tests\HardwareSetup;
use App\Modules\Challans\Models\Challan;
use App\Modules\Challans\Support\ChallanException;
use App\Modules\Challans\Support\Challans;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Modules\SiteCredits\Support\SiteBook;
use App\Modules\SiteCredits\Support\Sites;
use App\Modules\SiteCredits\Support\SiteSales;
use App\Modules\SiteDeliveries\Models\SiteDelivery;
use App\Modules\SiteDeliveries\Support\Deliveries;
use App\Modules\SiteDeliveries\Support\DeliveryBook;
use App\Modules\SiteDeliveries\Support\DeliveryException;
use App\Modules\SiteDeliveries\Support\DeliveryNews;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M64.03 Deliveries to sites and the hired vehicle. Added by hand (batch 38). */
class SiteDeliveriesTest extends TestCase
{
    use HardwareSetup;
    use RefreshDatabase;

    private BuildGood $rod;

    private BuildGood $cement;

    private CustomerSite $site;

    private Voucher $sale;

    private function ready(): void
    {
        $this->rod = $this->good('rod', ['size' => '12'], ['buy_price' => '88000', 'sell_price' => '92000']);
        $this->cement = $this->good('cement', [], ['buy_price' => '450', 'sell_price' => '500']);
        $this->buy($this->rod, '3', 'ton', '88000');
        $this->buy($this->cement, '200', 'bag', '450');
        $this->site = Sites::add($this->business, ['party_id' => (string) $this->party()->id, 'name' => 'মিরপুর ৬ তলা', 'place' => 'রোড ৭', 'receiver_name' => 'সোহেল'], $this->by());
        $this->sale = SiteSales::give($this->business, $this->site, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-20', 'lines' => [['what' => $this->rod->item_id.':'.$this->unit('ton'), 'qty' => '2', 'rate' => null], ['what' => $this->cement->item_id.':'.$this->unit('bag'), 'qty' => '100', 'rate' => null]]], $this->by());
    }

    /** @param list<string> $qty by line of the sale @param array<string, mixed> $more */
    private function send(array $qty, array $more = []): SiteDelivery
    {
        $ids = SalesBook::lines($this->sale, 'item')->pluck('id')->map(strval(...))->all();

        return Deliveries::create($this->business, (string) $this->sale->id, $more + ['form_key' => (string) Str::uuid(), 'day' => '2026-12-26', 'lines' => array_combine($ids, $qty), 'vehicle' => 'truck', 'vehicle_number' => 'ট ১১-০০০০', 'driver_name' => 'আলম'], $this->by());
    }

    /** @param array<string, mixed> $more */
    private function straight(array $more = []): SiteDelivery
    {
        return Deliveries::straight($this->business, $more + ['form_key' => (string) Str::uuid(), 'day' => '2026-12-24', 'site_id' => (string) $this->site->id, 'supplier_name' => 'নমুনা ডিপো', 'bought_pay' => 'none', 'lines' => [['what' => $this->rod->item_id.':'.$this->unit('ton'), 'qty' => '5', 'buy' => '87000', 'rate' => '91000']], 'vehicle' => 'truck'], $this->by());
    }

    private function refuses(string $why, Closure $do): void
    {
        try {
            $do();
            $this->fail($why);
        } catch (DeliveryException|ChallanException $e) {
            $this->assertSame($why, $e->reason);
        } catch (VoucherException $e) {
            $this->assertSame($why, $e->codeKey);
        }
    }

    private function left(): int
    {
        return SiteBook::figures($this->business, collect([$this->site]))[(string) $this->site->id]['left'];
    }

    public function test_in_parts_and_never_more_than_is_left(): void
    {
        $this->ready();
        $one = $this->send(['1.5', '100']);
        $this->assertSame(['planned', 'সোহেল'], [$one->state, $one->challan->delivered_to_name]);
        $this->assertNull($one->challan->delivered_to_address); // the place is with the site, encrypted
        $this->assertNull($one->challan->delivered_to_mobile);
        $this->assertCount(1, DeliveryBook::sales($this->business));
        $this->refuses('over_left', fn () => $this->send(['1', '']));
        $two = $this->send(['0.5', ''], ['day' => '2026-12-28']);
        $this->assertSame([], DeliveryBook::sales($this->business));
        $this->assertSame('1000.000', $this->here($this->rod)); // the sale moved the stock, no vehicle does

        Deliveries::leave($this->business, $one);
        Deliveries::arrive($this->business, $one->fresh(['challan']), 'রফিক', null, $this->by());
        $this->assertSame(['arrived', Challan::DELIVERED, 'রফিক'], [$one->fresh()->state, $one->challan->fresh()->status, $one->challan->fresh()->received_by]);
        $this->refuses('over', fn () => Deliveries::arrive($this->business, $one->fresh(['challan']), null, null, $this->by()));
        // Delivered on the page of the challan: the delivery is there too; cancelled there: refused.
        $this->refuses('site_delivery', fn () => Challans::cancel($two->challan, 'আজ যাবে না', $this->by()));
        Deliveries::cancel($this->business, $two, 'আজ যাবে না', $this->by());
        $this->assertSame([SiteDelivery::CANCELLED, Challan::CANCELLED], [$two->fresh()->state, $two->challan->fresh()->status]);
        $three = $this->send(['0.5', '']);
        Challans::deliver($this->business, $three->challan, null, null, $this->by());
        $this->assertSame('arrived', $three->fresh()->state);
        $this->assertTrue($this->sale->fresh()->isPosted());
    }

    public function test_the_hire_and_who_bears_it(): void
    {
        $this->ready();
        $cash = $this->account('1010');
        $before = $this->left();
        // The shop, paid now.
        $a = $this->send(['0.5', ''], ['hire_by' => 'shop', 'hire' => '1500', 'hire_pay' => 'now', 'hire_account_id' => $cash]);
        $this->assertSame([150000, $before], [$this->holds('5120'), $this->left()]);
        $this->refuses('hire_twice', fn () => Deliveries::hire($this->business, $a, ['hire_by' => 'shop', 'hire' => '1', 'hire_account_id' => $cash], $this->by()));
        // On the bill of the customer; the vehicle is owed.
        $b = $this->send(['0.5', ''], ['hire_by' => 'bill', 'charge' => '2000', 'hire' => '1800', 'hire_pay' => 'owed', 'hire_party_name' => 'মালেক ট্রান্সপোর্ট']);
        $this->assertSame([330000, $before + 200000], [$this->holds('5120'), $this->left()]);
        $this->assertSame(180000, Suppliers::owed($this->business, (string) $b->fresh('hireVoucher')->hireVoucher->party_id));
        $this->assertSame((string) $this->site->id, (string) SiteSales::siteOf((string) $b->fresh()->hire_sale_id)->id);
        // He pays the driver himself: nothing in the books.
        $n = Voucher::query()->count();
        $c = $this->send(['0.5', ''], ['hire_by' => 'customer', 'hire' => '900']);
        $this->assertSame([$n, 90000, null], [Voucher::query()->count(), $c->fresh()->hire_paisa, $c->fresh()->hire_voucher_id]);
        $this->refuses('owner', fn () => $this->send(['0.5', ''], ['hire_by' => 'shop', 'hire' => '10', 'hire_pay' => 'owed']));
        $this->refuses('charge', fn () => $this->send(['0.5', ''], ['hire_by' => 'bill', 'hire' => '10', 'hire_account_id' => $cash]));
        $this->assertSame(3, SiteDelivery::query()->count());

        // The report is what the books say.
        $f = DeliveryBook::figures($this->business, '2026-12-01', '2026-12-31');
        $this->assertSame([3, $this->holds('5120'), 200000, 90000], [$f['n'], $f['hire'], $f['charge'], $f['direct']]);
        $this->assertSame([330000, 200000], [array_sum(array_column($f['sites'], 'hire')), array_sum(array_column($f['vehicles'], 'charge'))]);

        // Taken back from the common page: the delivery has no hire and can get one again.
        Vouchers::reverse($a->fresh('hireVoucher')->hireVoucher, 'ভুল লেখা হয়েছিল', $this->by());
        $this->assertNull($a->fresh()->hire_voucher_id);
        Deliveries::hire($this->business, $a->fresh(), ['hire_by' => 'shop', 'hire' => '1600', 'hire_account_id' => $cash], $this->by());
        $this->assertSame(340000, $this->holds('5120'));
        // Called off: its hire goes, the sale of the goods stays.
        Deliveries::cancel($this->business, $b->fresh(), 'গাড়ি আসেনি', $this->by());
        $this->assertSame([160000, $before], [$this->holds('5120'), $this->left()]);
        $this->assertSame([160000, 0], [DeliveryBook::figures($this->business, '2026-12-01', '2026-12-31')['hire'], DeliveryBook::figures($this->business, '2026-12-01', '2026-12-31')['charge']]);
        Deliveries::unhire($this->business, $a->fresh(), 'ভাড়া লাগেনি', $this->by());
        $this->assertSame([0, null], [$this->holds('5120'), $a->fresh()->hire_by]);
        $this->balanced();
    }

    public function test_straight_from_the_company_and_undone_together(): void
    {
        $this->ready();
        $before = [$this->here($this->rod), $this->left(), (int) $this->rod->item->fresh()->stockCost->value_paisa];
        $d = $this->straight(['hire_by' => 'bill', 'charge' => '5000', 'hire' => '4500', 'hire_account_id' => $this->account('1010'), 'paid' => '100000', 'payment_account_id' => $this->account('1010')]);
        $this->assertSame($before[0], $this->here($this->rod)); // came and went in one go
        $this->assertSame([43500000, 45500000], [(int) $d->purchase->total_paisa, (int) $d->sale->total_paisa]);
        $this->assertSame(43500000, Suppliers::owed($this->business, (string) $d->purchase->party_id));
        $this->assertSame($before[1] + 45500000 - 10000000 + 500000, $this->left());
        $this->assertSame(['straight', 'নমুনা ডিপো'], [$d->source, $d->purchase->party->name]);

        // Neither half goes alone.
        $this->refuses('site_delivery', fn () => SalesService::reverseSale($d->sale->fresh(), 'ভুল লেখা হয়েছিল', $this->by()));
        $this->refuses('site_delivery', fn () => PurchaseBook::reverse($d->purchase->fresh(), 'ভুল লেখা হয়েছিল', $this->by()));
        Deliveries::cancel($this->business, $d, 'ভুল লেখা হয়েছিল', $this->by());
        $this->assertSame($before, [$this->here($this->rod), $this->left(), (int) $this->rod->item->fresh()->stockCost->value_paisa]);
        $this->assertSame(0, Suppliers::owed($this->business, (string) $d->purchase->party_id));
        $this->assertFalse($d->purchase->fresh()->isPosted() || $d->sale->fresh()->isPosted());
        $this->refuses('cancelled', fn () => Deliveries::cancel($this->business, $d, 'আবার একবার', $this->by()));
        $this->assertFalse(Deliveries::$undoing);
        $this->balanced();
    }

    public function test_a_straight_one_with_goods_that_came_back_is_not_undone_by_halves(): void
    {
        $this->ready();
        $before = [$this->here($this->rod), $this->left(), $this->holds('5120')];
        $d = $this->straight(['hire_by' => 'bill', 'charge' => '5000', 'hire' => '4500', 'hire_account_id' => $this->account('1010')]);
        $line = SalesBook::lines($d->sale, 'item')->first();
        $back = SalesService::createReturn($this->business, $d->sale, ['voucher_date' => '2026-12-26', 'return_reason' => 'এক টন বেশি ছিল', 'lines' => [(string) $line->id => ['qty' => '1']], 'refunds' => []], $this->by());
        $now = [$this->here($this->rod), $this->left(), $this->holds('5120')];

        try {
            Deliveries::cancel($this->business, $d, 'ভুল লেখা হয়েছিল', $this->by());
            $this->fail('undone');
        } catch (VoucherException|\App\Modules\Sales\Support\SalesException) {
            $this->assertSame($now, [$this->here($this->rod), $this->left(), $this->holds('5120')]);
            $this->assertSame('planned', $d->fresh()->state);
        }

        SalesService::reverseReturn($back, 'ভুল লেখা হয়েছিল', $this->by());
        Deliveries::cancel($this->business, $d->fresh(), 'ভুল লেখা হয়েছিল', $this->by());
        $this->assertSame($before, [$this->here($this->rod), $this->left(), $this->holds('5120')]);
        $this->balanced();
    }

    public function test_a_sale_on_a_delivery_stays_and_a_form_sent_twice(): void
    {
        $this->ready();
        $key = (string) Str::uuid();
        $d = $this->send(['1', ''], ['form_key' => $key]);
        $this->assertSame((string) $d->id, (string) $this->send(['1', ''], ['form_key' => $key])->id);
        $this->refuses('site_delivery', fn () => SalesService::reverseSale($this->sale->fresh(), 'ভুল লেখা হয়েছিল', $this->by()));
        $s = $this->straight(['form_key' => $other = (string) Str::uuid()]);
        $this->assertSame((string) $s->id, (string) $this->straight(['form_key' => $other])->id);
        $this->assertSame(2, SiteDelivery::query()->count());
        Deliveries::cancel($this->business, $d, 'আজ যাবে না', $this->by());
        SalesService::reverseSale($this->sale->fresh(), 'ভুল লেখা হয়েছিল', $this->by());
        $this->assertFalse($this->sale->fresh()->isPosted());
        // A sale without a site gets the one that was chosen; one of somebody else is refused.
        $this->sale = $this->sell([[$this->cement, '5', 'bag', '500']], $this->site->party, '0', '2026-12-25');
        $this->assertSame((string) $this->site->id, (string) $this->send(['5'], ['site_id' => (string) $this->site->id])->customer_site_id);
        $this->sale = $this->sell([[$this->cement, '5', 'bag', '500']], $this->party('নাজমা'), '0', '2026-12-25');
        $this->refuses('site', fn () => $this->send(['5'], ['site_id' => (string) $this->site->id]));
    }

    public function test_the_forms_and_pages_in_both_languages(): void
    {
        $this->ready();
        $this->rod->item->forceFill(['name' => 'Rod 12 mm', 'name_en' => 'Rod 12 mm'])->save();
        $this->cement->item->forceFill(['name' => 'Cement', 'name_en' => 'Cement'])->save();
        $this->site->forceFill(['name' => 'Demo house', 'place' => 'Lane 7', 'receiver_name' => 'Demo guard'])->save();
        $this->site->party->forceFill(['name' => 'Demo Builder', 'mobile' => '+8801711223344'])->save();
        DB::table('voucher_lines')->where('voucher_id', $this->sale->id)->update(['description' => 'Rod']);
        [$rod, $cement] = SalesBook::lines($this->sale, 'item')->pluck('id')->map(strval(...))->all();
        $this->english(route('panel.site_deliveries.create'));
        $this->english(route('panel.site_deliveries.create', ['sale' => $this->sale->id]));
        $this->english(route('panel.site_deliveries.straight'));
        $this->post(route('panel.site_deliveries.store'), ['form_key' => (string) Str::uuid(), 'sale' => (string) $this->sale->id, 'day' => '২০২৬-১২-২৫', 'lines' => [$rod => '১.২', $cement => ''], 'vehicle' => 'truck', 'vehicle_number' => 'T 11-0000', 'driver_name' => 'Demo driver', 'hire_by' => 'shop', 'hire' => '১,৫০০', 'hire_pay' => 'now', 'hire_account_id' => $this->account('1010')])->assertSessionHasNoErrors()->assertRedirect();
        $d = SiteDelivery::query()->firstOrFail();
        $this->assertSame([150000, '1.200'], [$d->hire_paisa, (string) $d->challan->lines->first()->qty]);

        foreach ([route('panel.site_deliveries.index'), route('panel.site_deliveries.index', ['show' => 'all', 'site' => $this->site->id]), route('panel.site_deliveries.show', $d), route('panel.site_deliveries.report'), route('panel.site_deliveries.report', ['export' => 'pdf'])] as $url) {
            $this->english($url);
        }

        $this->withSession(['locale' => 'bn'])->get(route('panel.site_deliveries.index'))->assertSee(__('site_deliveries.late', [], 'bn'));
        // The slip: place and weight, no price; the mobile only when asked for.
        $this->get(route('panel.site_deliveries.slip', $d))->assertOk()->assertSee('Lane 7')->assertSee('১,২০০')->assertDontSee('৯২,০০০')->assertDontSee('১,১০,৪০০')->assertDontSee('1711223344')->assertDontSee('১৭১১২২৩৩৪৪');
        $this->get(route('panel.site_deliveries.slip', ['delivery' => $d, 'mobile' => 1]))->assertOk()->assertSee('১৭১১২২৩৩৪৪');
        $this->put(route('panel.site_deliveries.update', $d), ['day' => '2026-12-27', 'vehicle' => 'pickup', 'driver_name' => 'Another'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-27', 'Another'], [$d->fresh()->day->toDateString(), $d->fresh()->driver_name]);
        $this->post(route('panel.site_deliveries.leave', $d))->assertSessionHasNoErrors();
        $this->post(route('panel.site_deliveries.arrive', $d), ['received_by' => 'Demo guard'])->assertSessionHasNoErrors();
        $this->delete(route('panel.site_deliveries.unhire', $d), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->delete(route('panel.site_deliveries.unhire', $d), ['reason' => 'No hire was needed'])->assertSessionHasNoErrors();
        $this->post(route('panel.site_deliveries.hire', $d), ['hire_by' => 'bill', 'charge' => '৮০০', 'hire' => ''])->assertSessionHasNoErrors();
        $this->assertSame([80000, null], [$d->fresh()->charge_paisa, $d->fresh()->hire_voucher_id]);
        $this->english(route('panel.site_deliveries.show', $d));

        $form = ['form_key' => (string) Str::uuid(), 'day' => '2026-12-26', 'site_id' => (string) $this->site->id, 'supplier_name' => 'Demo depot', 'bought_pay' => 'part', 'bought_paid' => '১০০০', 'bought_account_id' => $this->account('1010'), 'lines' => [['what' => $this->rod->item_id.':'.$this->unit('ton'), 'qty' => '২', 'buy' => '', 'rate' => '']]];
        $this->post(route('panel.site_deliveries.straight.store'), ['lines' => []] + $form)->assertSessionHasErrors('lines');
        $this->post(route('panel.site_deliveries.straight.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $s = SiteDelivery::query()->where('source', 'straight')->firstOrFail();
        $this->assertSame([17600000, 100000, 18400000], [(int) $s->purchase->total_paisa, (int) $s->purchase->paid_paisa, (int) $s->sale->total_paisa]);
        $this->english(route('panel.site_deliveries.show', $s));
        $this->post(route('panel.site_deliveries.cancel', $s), ['reason' => 'It was wrong'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $s->fresh()->state);
        $this->balanced();
    }

    public function test_who_may(): void
    {
        $this->ready();
        $d = $this->send(['1', ''], ['hire_by' => 'shop', 'hire' => '500', 'hire_account_id' => $this->account('1010')]);
        $this->only(['commerce.hardware.delivery.view']);
        $this->get(route('panel.site_deliveries.show', $d))->assertOk();
        $this->get(route('panel.site_deliveries.slip', ['delivery' => $d, 'mobile' => 1]))->assertOk()->assertDontSee(substr((string) $this->site->party->mobile, -8));
        $this->get(route('panel.site_deliveries.create'))->assertForbidden();
        $this->post(route('panel.site_deliveries.leave', $d))->assertForbidden();
        // Who only sends goods writes no hire, no purchase, and takes no money back.
        $this->only(['commerce.hardware.delivery.view', 'commerce.hardware.delivery.manage']);
        $this->get(route('panel.site_deliveries.straight'))->assertForbidden();
        $this->get(route('panel.site_deliveries.create', ['sale' => $this->sale->id]))->assertOk()->assertDontSee('name="hire_by"', false);
        $this->post(route('panel.site_deliveries.hire', $d), ['hire_by' => 'shop', 'hire' => '1'])->assertForbidden();
        $this->post(route('panel.site_deliveries.cancel', $d), ['reason' => 'গাড়ি আসেনি'])->assertSessionHas('error', __('site_deliveries.errors.may_not'));
        $rod = (string) SalesBook::lines($this->sale, 'item')->first()->id;
        $this->post(route('panel.site_deliveries.store'), ['form_key' => (string) Str::uuid(), 'sale' => (string) $this->sale->id, 'day' => '2026-12-26', 'lines' => [$rod => '0.5'], 'hire_by' => 'shop', 'hire' => '500', 'hire_account_id' => $this->account('1010')])->assertSessionHasNoErrors();
        $this->assertSame(50000, $this->holds('5120'));
        $this->owner('hardware');
        $this->hardwareOn(\App\Support\Access\CurrentBusiness::get());
        $this->get(route('panel.site_deliveries.show', $d))->assertNotFound();
        $this->post(route('panel.site_deliveries.cancel', $d), ['reason' => 'কারণ আছে'])->assertNotFound();
    }

    /** Vouchers are seen by more people than the sites are, and stay when the names are wiped. */
    public function test_the_paper_of_the_hire_does_not_name_the_site(): void
    {
        $this->ready();
        $d = $this->send(['1', ''], ['hire_by' => 'shop', 'hire' => '500', 'hire_account_id' => $this->account('1010')]);
        $notes = (string) $d->fresh('hireVoucher')->hireVoucher->notes;
        $this->assertStringContainsString((string) $d->challan->number, $notes);
        $this->assertStringNotContainsString($this->site->name, $notes);
    }

    /** Places of customers and vehicle hire: not for a viewer from the start, as with the sites themselves. */
    public function test_a_viewer_does_not_see_deliveries_at_the_start(): void
    {
        $viewer = \App\Support\Access\Permissions::templates()['viewer'];
        $this->assertNotContains('commerce.hardware.site.view', $viewer);
        $this->assertNotContains('commerce.hardware.delivery.view', $viewer);
    }

    public function test_the_driver_on_the_challan_goes_with_the_account_too(): void
    {
        $this->ready();
        $d = $this->send(['1', ''], ['note' => 'কথা']);
        $this->assertNotNull($d->challan->fresh()->vehicle_note);
        Deliveries::forget($this->by());
        $this->assertNotNull($d->challan->fresh()->vehicle_note);
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        Deliveries::forget($this->by());
        $this->assertSame([null, null, '-'], [$d->challan->fresh()->vehicle_note, $d->challan->fresh()->notes, $d->challan->fresh()->delivered_to_name]);
    }

    public function test_one_line_in_the_morning_without_names(): void
    {
        $this->ready();
        $this->send(['0.5', '']);
        $this->send(['0.5', ''], ['day' => '2026-12-24']);
        $this->send(['0.5', ''], ['day' => '2026-12-30']);
        $this->assertSame(0, DeliveryNews::run()); // noon
        $this->clockAt('2026-12-26 08:10');
        $this->assertSame(1, DeliveryNews::run());
        DeliveryNews::run();
        $all = Notification::query()->where('type', 'site_delivery.day')->where('channel', Notification::IN_APP)->get();
        $this->assertCount(1, $all);
        $said = json_encode($all->first()->getAttributes(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('মিরপুর', $said);
        $this->assertStringNotContainsString('করিম', $said);
        Deliveries::forget($this->by());
        $this->assertSame(3, SiteDelivery::query()->whereNotNull('driver_name')->count());
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        Deliveries::forget($this->by());
        $this->assertSame(0, DB::table('site_deliveries')->whereNotNull('driver_name')->count());
    }
}
