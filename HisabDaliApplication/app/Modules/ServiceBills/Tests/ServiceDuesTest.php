<?php

namespace App\Modules\ServiceBills\Tests;

use App\Models\Business;
use App\Modules\Commission\Models\CommissionInvoice;
use App\Modules\Commission\Support\CommissionInvoices;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Commission\Support\SellerPayments;
use App\Modules\Commission\Support\SellerStanding;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\ServiceBills\Models\MonthFee;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBills\Support\MonthlyFees;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Offers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.09, M81.14 What a provider owes HisabDali: the ledger of the sellers, its monthly invoice, stopping, and the fee of a month. Added by hand (batch 23). */
class ServiceDuesTest extends TestCase
{
    use BillTestSetup;
    use RefreshDatabase;

    private function business(?Provider $p = null): Business
    {
        return ($p ?? $this->cool)->business;
    }

    private function at(string $time): void
    {
        $this->travelTo(Carbon::parse($time, 'Asia/Dhaka'));
    }

    public function test_the_page_of_dues_is_open_for_a_provider_without_a_shop(): void
    {
        $this->done($this->started([], ['commission_bp' => 1000, 'buyer_fee_paisa' => 2000, 'job_fee_paisa' => 1000]));
        $this->asProvider();
        $page = $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee('৳৮০.০০')->assertSee(__('seller_dues.kinds.service_fee'))->assertSee(__('seller_dues.kinds.job_fee'))->assertSee('SI-26-000001')
            ->assertSee(__('seller_dues.service.intro'))->assertDontSee(__('seller_dues.panel.intro'));
        $page->assertSee(route('panel.seller_dues.index'));
        $this->asProvider();
        $this->withSession(['locale' => 'en'])->get(route('panel.seller_dues.index'))->assertOk()->assertSee(__('seller_dues.kinds.service_fee', [], 'en'))->assertSee(__('seller_dues.service.intro', [], 'en'))->assertDontSee('seller_dues.');
        app()->setLocale('bn');
        // The other one has nothing, and sees nothing of this.
        $this->asProvider($this->cold);
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertDontSee('SI-26-000001')->assertSee(__('seller_dues.nothing'));
    }

    public function test_a_monthly_invoice_with_jobs_and_fees_on_lines_of_their_own(): void
    {
        CommissionSettings::fake(['vat_percent' => '15']);
        $b = $this->started([], ['commission_bp' => 1000, 'buyer_fee_paisa' => 2000, 'job_fee_paisa' => 1000]);
        $this->quote($b, [['part', 'পাইপ', '1', 500]]);
        $this->done($b);
        $this->done($this->started(['slot' => '16-18'], ['commission_bp' => 0, 'job_fee_paisa' => 1000]));
        SellerLedger::monthly((string) $this->cool->business_id, 30000, '12-2026');
        SellerLedger::adjust($this->business(), -500, 'ভুল ছিল', null);

        $this->at('2027-01-01 01:10');
        $this->assertSame(1, CommissionInvoices::make());
        $invoice = CommissionInvoice::query()->sole();
        $this->assertSame([0, 0, 2, 150000, 5000, 750, 34000, -500, 39250, 39250], [$invoice->orders, $invoice->sales_paisa, $invoice->jobs, $invoice->jobs_paisa, $invoice->commission_paisa, $invoice->vat_paisa, $invoice->fees_paisa, $invoice->other_paisa, $invoice->total_paisa, $invoice->unpaid_paisa]);
        $this->assertSame($this->balance(), $invoice->total_paisa);
        $this->asProvider();
        $this->get(route('panel.seller_dues.invoice', $invoice))->assertOk()->assertSee(__('seller_dues.invoices.jobs'))->assertSee('৳৩৪০.০০')->assertDontSee(__('seller_dues.invoices.orders'))->assertSee(__('seller_dues.kinds.monthly_fee'));
        $this->assertStringContainsString($invoice->number, $this->news($this->business()->owner, 'service.dues')[0]);
        $this->asProvider($this->cold);
        $this->get(route('panel.seller_dues.invoice', $invoice))->assertNotFound();
    }

    public function test_who_owes_too_much_gets_no_new_bookings_until_it_is_paid(): void
    {
        $owner = $this->business()->owner;
        $going = $this->started();
        SellerLedger::adjust($this->business(), 170000, 'পরীক্ষার বাকি', null);
        $this->assertStringContainsString(__('seller_dues.notice_service.near.title'), $this->news($owner, 'service.dues')[0]);
        SellerLedger::adjust($this->business(), 40000, 'পরীক্ষার বাকি', null);
        $this->assertTrue($this->cool->isBookable());
        $this->asProvider();
        $this->get(route('panel.service_provider.show'))->assertOk()->assertSee(__('seller_dues.service.over'));

        $this->at('2026-12-31 09:00');
        SellerStanding::run();
        $this->assertFalse($this->cool->isBookable());
        $this->assertSame(__('seller_dues.notice_service.stopped_limit.title'), $this->news($owner, 'service.dues')[0]);
        $names = fn () => Offers::cards($this->item, 'dhaka', 'সাভার')->map(fn ($c) => $c->provider->name)->all();
        $this->assertSame(['ঠান্ডা ঘর'], $names());
        foreach (['panel.service_provider.show', 'panel.service_bookings.index', 'panel.seller_dues.index'] as $page) {
            $this->get(route($page))->assertOk()->assertSee(__('seller_dues.service.stopped_title'))->assertDontSee(__('seller_dues.panel.stopped_title'));
        }
        $this->get(route('services.provider', $this->cool->slug))->assertOk()->assertSee(__('service_providers.public.resting'));
        $this->asBuyer()->send(['day' => '2027-01-02'])->assertSessionHasErrors();

        // What it has goes on, and the money of it.
        $bill = $this->done($going);
        Bills::take($bill, 'cash', 50000, null, (string) Str::uuid(), null);
        $this->assertSame('paid', $bill->refresh()->state);

        SellerPayments::record($this->business(), ['method' => 'bkash', 'sender_account' => null, 'txn_id' => 'SVC123', 'amount_paid_paisa' => 210000, 'paid_on' => '2026-12-31'], null, null);
        $this->assertTrue($this->cool->isBookable());
        $this->assertEqualsCanonicalizing(['কুল কেয়ার', 'ঠান্ডা ঘর'], $names());
        // Two notices of the same second: the money, and that bookings come in again.
        $this->assertSame(1, DB::table('notifications')->where('user_id', $owner->getKey())->where('channel', 'in_app')->where('title', __('seller_dues.notice_service.back.title'))->count());
    }

    public function test_a_shop_that_also_does_services_hears_of_both(): void
    {
        (new SellerProfile)->forceFill(['business_id' => $this->cool->business_id, 'application_no' => 'SL-26-000001', 'full_name' => 'মালিক', 'mobile' => '+8801711223344', 'address' => 'সাভার'])->save();
        $this->business()->modules()->updateOrCreate(['module' => 'M15'], ['enabled' => true]);
        SellerLedger::adjust($this->business(), 170000, 'পরীক্ষার বাকি', null);
        [$title, $body] = $this->news($this->business()->owner, 'commission.dues');
        $this->assertSame(__('seller_dues.notice.near.title'), $title);
        $this->assertStringContainsString('পণ্য', $body);
        $this->assertStringEndsWith(__('seller_dues.notice_service.also'), $body);
        $this->asProvider();
        $this->get(route('panel.seller_dues.index'))->assertOk()->assertSee(__('seller_dues.panel.near'))->assertSee(__('seller_dues.service.near'));
    }

    public function test_an_admin_finds_a_provider_among_those_who_owe(): void
    {
        SellerLedger::adjust($this->business(), 5000, 'পরীক্ষা', null);
        $this->signInAdmin(['super']);
        $this->get(route('admin.seller_dues.index', ['q' => $this->cool->number]))->assertOk()->assertSee($this->business()->name)->assertSee($this->cool->number);
        $this->get(route('admin.seller_dues.show', $this->business()))->assertOk()->assertSee($this->cool->number)->assertDontSee(__('shop_order.admin.seller_orders'));
        $this->post(route('admin.seller_dues.adjust', $this->business()), ['direction' => 'less', 'amount' => '৫০', 'reason' => 'মাফ'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->balance());
    }

    public function test_the_fee_of_a_month_comes_on_the_first_once_for_who_was_there(): void
    {
        $draft = $this->provider([[$this->item, [500]]], ['name' => 'অপেক্ষায়', 'state' => Provider::WAITING]);
        $rests = $this->provider([[$this->item, [500]]], ['name' => 'বিশ্রামে']);
        $rests->forceFill(['resting' => true])->save();
        $worked = $this->provider([[$this->item, [500]]], ['name' => 'বিশ্রামের আগে কাজ']);
        $this->done($this->started(['provider' => $worked->slug]));
        $worked->forceFill(['resting' => true])->save();

        $this->rules(['monthly_fee_on' => 1, 'monthly_fee_paisa' => 30000]);
        // Switched on in the middle of a month: nothing before the 1st.
        $this->assertSame(0, MonthlyFees::run());
        $this->at('2027-01-01 00:20');
        $new = $this->provider([[$this->item, [500]]], ['name' => 'নতুন']);
        $this->assertSame(3, MonthlyFees::run());
        $this->assertSame(0, MonthlyFees::run());
        $this->assertEqualsCanonicalizing([$this->cool->id, $this->cold->id, $worked->id], MonthFee::query()->where('month', '2027-01-01')->pluck('service_provider_id')->all());
        $this->assertSame([['monthly_fee' => 30000], [], [], []], [$this->ledger(), $this->ledger($rests), $this->ledger($draft), $this->ledger($new)]);
        $this->assertSame('জানুয়ারি মাসের সেবাদাতা ফি', $this->news($this->business()->owner, 'service.dues')[0]);

        $this->at('2027-01-02 00:20');
        $this->assertSame(0, MonthlyFees::run());
        $this->rules(['monthly_fee_on' => 0, 'monthly_fee_paisa' => 30000]);
        $this->at('2027-02-01 00:20');
        $this->assertSame(0, MonthlyFees::run());
        $this->rules(['monthly_fee_on' => 1, 'monthly_fee_paisa' => 40000]);
        $this->assertSame(3, MonthlyFees::run());
        $this->assertSame(70000, $this->balance());
        $this->assertSame(0, ServiceBooking::query()->where('service_provider_id', $rests->id)->count());
    }

    public function test_the_tables_go_and_come_back_with_rows_of_services_in_them(): void
    {
        $this->done($this->started([], ['commission_bp' => 1000, 'job_fee_paisa' => 1000]));
        $this->rules(['monthly_fee_on' => 1, 'monthly_fee_paisa' => 30000]);
        $this->at('2027-01-01 01:30');
        CommissionInvoices::make();
        MonthlyFees::run();
        $was = $this->balance();
        $path = fn (string $name) => require collect(glob(app_path('Modules/ServiceBills/Database/Migrations/*'.$name.'*.php')))->sole();
        $online = collect(glob(app_path('Modules/ServiceBills/Database/Migrations/2026_12_28_102500*.php')))->first();
        $online === null || (require $online)->down();
        $m = $path('open_the_seller_ledger_to_services');
        $m->down();
        $this->assertFalse(Schema::hasTable('service_month_fees'));
        $this->assertSame([6000, 1000], [(int) DB::table('commission_invoices')->value('total_paisa'), (int) DB::table('commission_invoices')->value('other_paisa')]);
        $m->up();
        $online === null || (require $online)->up();
        $this->assertSame($was, $this->balance());
        SellerLedger::monthly((string) $this->cool->business_id, 100, '02-2027');
        $this->assertSame($was + 100, $this->balance());
    }
}
