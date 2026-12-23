<?php

namespace App\Modules\LaundryBills\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\LaundryBills\Models\LaundryBill;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryClaims\Models\LaundryClaim;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryOrders\Tests\LaundrySetup;
use App\Modules\LaundryPrices\Database\Seeders\LaundryDemoSeeder;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M43.05 The pages of bills, advances and dues: from an order to the receipt, refusals in words, rights, another business, English. Added by hand (batch 27). */
class LaundryBillPagesTest extends TestCase
{
    use LaundrySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLaundry();
    }

    /** @return array<string, mixed> */
    private function form(?string $amount, array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'payments' => [['account_id' => $this->laundryCash, 'amount' => $amount], ['account_id' => '', 'amount' => '']]];
    }

    private function inEnglish(string $url): string
    {
        $this->laundryOwner->forceFill(['locale' => 'en'])->save();
        $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/\b(laundry_bills|laundry_claims|laundry_orders|laundry_sms)\.[a-z_]+/', (string) preg_replace('/(href|action|src|for|id|name)="[^"]*"/', '', $html), $url);
        $this->laundryOwner->forceFill(['locale' => 'bn'])->save();
        $this->withSession(['locale' => 'bn']);

        return $html;
    }

    public function test_the_pages_open_without_any_data(): void
    {
        foreach (['index' => 'none', 'waiting' => 'waiting.none', 'dues' => 'dues.none', 'advances' => 'advances.none'] as $page => $words) {
            $this->get(route('panel.laundry_bills.'.$page))->assertOk()->assertSee(__('laundry_bills.'.$words));
            $this->inEnglish(route('panel.laundry_bills.'.$page));
        }

        $this->get(route('panel.laundry_bills.create'))->assertRedirect(route('panel.laundry_bills.waiting'));
        $this->get(route('panel.laundry_bills.index', ['day' => 'আজ', 'q' => '%_']))->assertOk();
    }

    public function test_from_an_advance_in_bangla_digits_to_the_receipt(): void
    {
        LaundrySettings::save($this->laundry, ['terms' => 'রসিদ ছাড়া কাপড় দেওয়া হয় না।']);
        $order = $this->laundryOrder();
        $this->get(route('panel.laundry_bills.create', ['order' => $order, 'advance' => 1]))->assertOk()->assertSee('৳২৪০')->assertSee(__('laundry_bills.form.save_advance'));
        $this->post(route('panel.laundry_bills.advance', $order), $this->form(''))->assertSessionHasErrors('payments');
        $this->post(route('panel.laundry_bills.advance', $order), $this->form('১০০'))->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('panel.laundry_bills.create', ['order' => $order]))->assertOk()->assertSee('৳১৪০')->assertSee(__('laundry_bills.form.save'));

        $this->post(route('panel.laundry_bills.store', $order), $this->form('৫০', ['bill_discount_type' => 'percent', 'bill_discount_value' => '১০']))->assertSessionHasNoErrors();
        $bill = LaundryBill::query()->sole();
        $this->assertSame([21600, 6600], [$bill->total_paisa, Bills::figures($order->fresh())['due']]);
        $this->get(route('panel.laundry_bills.show', $bill))->assertOk()->assertSee('৳৬৬')->assertSee('রাশেদা বেগম')->assertDontSee('1711556677');
        $this->get(route('panel.laundry_bills.receipt', $bill))->assertOk()->assertSee('রসিদ ছাড়া কাপড় দেওয়া হয় না।')->assertSee(__('laundry_bills.receipt.before'))->assertSee('শার্ট, ধোয়া ও ইস্ত্রি')->assertDontSee('1711556677');

        // What is due on it.
        $this->get(route('panel.laundry_bills.create', ['order' => $order]))->assertOk()->assertSee(__('laundry_bills.form.save_due'));
        $this->post(route('panel.laundry_bills.store', $order), $this->form(null))->assertSessionHasNoErrors()->assertRedirect(route('panel.laundry_bills.show', $bill));
        $this->assertSame(0, Bills::figures($order->fresh())['due']);
        $this->get(route('panel.laundry_bills.create', ['order' => $order]))->assertRedirect(route('panel.laundry_bills.show', $bill));
        $this->get(route('panel.laundry_bills.index', ['q' => $order->number()]))->assertOk()->assertSee('রাশেদা বেগম');
        $this->get(route('panel.laundry_bills.index', ['q' => 'রাশেদা']))->assertOk()->assertSee(route('panel.laundry_bills.show', $bill));
        $this->get(route('panel.sales.show', $bill->voucher_id))->assertOk()->assertSee(__('laundry_bills.mark.bill', ['n' => $order->number()]));

        foreach (['show', 'receipt'] as $page) {
            $this->inEnglish(route('panel.laundry_bills.'.$page, $bill));
        }
        $this->assertStringContainsString('Shirt, Wash and iron', $this->inEnglish(route('panel.laundry_bills.show', $bill)));
    }

    public function test_without_an_account_the_whole_is_paid_or_a_mobile_is_given(): void
    {
        $order = $this->laundryOrder(null, ['party_id' => null, 'name' => 'করিম']);
        $this->inEnglish(route('panel.laundry_bills.create', ['order' => $order]));
        $this->from(route('panel.laundry_bills.create', ['order' => $order]))->post(route('panel.laundry_bills.store', $order), $this->form('100'))->assertSessionHasErrors('party_id');
        $this->post(route('panel.laundry_bills.advance', $order), $this->form('100'))->assertSessionHasErrors('new_mobile');
        $this->post(route('panel.laundry_bills.store', $order), $this->form('100', ['new_name' => 'করিম', 'new_mobile' => '০১৭১১২২৩৩৯৯']))->assertSessionHasNoErrors();
        $this->assertSame('+8801711223399', $order->fresh()->party->mobile);
        $this->get(route('panel.laundry_bills.dues'))->assertOk()->assertSee('করিম')->assertSee('৳১৪০');
        $this->inEnglish(route('panel.laundry_bills.dues'));
    }

    public function test_the_bill_is_taken_back_and_the_order_waits_again(): void
    {
        $order = $this->laundryOrder();
        LaundryOrder::query()->whereKey($order->getKey())->update(['state' => 'ready']);
        $this->get(route('panel.laundry_bills.waiting'))->assertOk()->assertSee(route('panel.laundry_bills.create', ['order' => $order]));
        $bill = Bills::create($order, [], $this->laundryUserId);
        $this->get(route('panel.laundry_bills.waiting'))->assertOk()->assertDontSee(route('panel.laundry_bills.create', ['order' => $order]));
        $this->post(route('panel.laundry_bills.reverse', $bill), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.laundry_bills.reverse', $bill), ['reason' => 'ভুল অর্ডারে বিল হয়েছিল'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(0, SalesBook::receivable((string) $this->laundry->getKey(), (string) $this->rasheda->getKey()));
        $this->get(route('panel.laundry_bills.show', $bill))->assertOk()->assertSee('ভুল অর্ডারে বিল হয়েছিল');
        $this->get(route('panel.laundry_bills.receipt', $bill))->assertOk();
    }

    public function test_an_advance_of_a_cancelled_order_is_handed_back(): void
    {
        $order = $this->laundryOrder();
        Bills::advance($order, [['account_id' => $this->laundryCash, 'amount' => '100']], $this->laundryUserId);
        Orders::cancel($order, 'গ্রাহক কাপড় ফেরত নিলেন', $this->laundryUserId);
        $this->get(route('panel.laundry_bills.create', ['order' => $order]))->assertRedirect(route('panel.laundry_bills.advances'));
        $this->get(route('panel.laundry_bills.advances'))->assertOk()->assertSee('৳১০০')->assertSee(__('laundry_bills.advances.back'));
        $this->inEnglish(route('panel.laundry_bills.advances'));
        $this->asLaundryStaff();
        $this->get(route('panel.laundry_bills.advances'))->assertOk()->assertDontSee(route('panel.laundry_bills.back', $order));
        $this->post(route('panel.laundry_bills.back', $order), ['reason' => 'গ্রাহক ফেরত চাইলেন'])->assertForbidden();
        $this->asLaundryOwner();
        $this->post(route('panel.laundry_bills.back', $order), ['reason' => 'গ্রাহক ফেরত চাইলেন'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(0, SalesBook::receivable((string) $this->laundry->getKey(), (string) $this->rasheda->getKey()));
        $this->get(route('panel.laundry_bills.advances'))->assertOk()->assertSee(__('laundry_bills.advances.none'));
    }

    public function test_rights_the_module_and_another_business(): void
    {
        $order = $this->laundryOrder();
        $bill = Bills::create($order, [], $this->laundryUserId);
        $this->asLaundryStaff();
        $this->get(route('panel.laundry_bills.show', $bill))->assertOk()->assertDontSee(route('panel.laundry_bills.reverse', $bill));
        $this->post(route('panel.laundry_bills.reverse', $bill), ['reason' => 'ভুল অর্ডারে বিল হয়েছিল'])->assertForbidden();
        $this->post(route('panel.laundry_bills.store', $order), $this->form('10'))->assertSessionHasNoErrors();
        $this->asLaundryStaff('viewer');
        $this->get(route('panel.laundry_bills.index'))->assertOk();
        $this->get(route('panel.laundry_bills.create', ['order' => $order]))->assertForbidden();
        $this->post(route('panel.laundry_bills.store', $order), $this->form('10'))->assertForbidden();

        $this->asLaundryOwner();
        $this->laundryModule('M43', false);
        $this->assertNotSame(200, $this->get(route('panel.laundry_bills.index'))->getStatusCode());
        $this->signInOwner('laundry');
        $this->get(route('panel.laundry_bills.show', $bill))->assertNotFound();
        $this->get(route('panel.laundry_bills.receipt', $bill))->assertNotFound();
        $this->post(route('panel.laundry_bills.store', $order), $this->form('10'))->assertNotFound();
        $this->get(route('panel.laundry_bills.create', ['order' => $order->getKey()]))->assertRedirect(route('panel.laundry_bills.waiting'));
    }

    public function test_the_demo_has_a_bill_an_advance_and_a_claim(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(LaundryDemoSeeder::class);
        $this->seed(LaundryDemoSeeder::class);
        $demo = LaundryDemoSeeder::business();
        $this->assertSame([1, 1, 1], [
            LaundryBill::query()->withoutGlobalScope('business')->where('business_id', $demo->getKey())->count(), LaundryClaim::query()->withoutGlobalScope('business')->where('business_id', $demo->getKey())->count(),
            Voucher::query()->withoutGlobalScope('business')->where('business_id', $demo->getKey())->where('voucher_type', 'collection')->count(),
        ]);
    }
}
