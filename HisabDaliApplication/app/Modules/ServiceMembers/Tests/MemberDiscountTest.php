<?php

namespace App\Modules\ServiceMembers\Tests;

use App\Models\User;
use App\Models\Voucher;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBooks\Support\JobBooks;
use App\Modules\ServiceBooks\Support\ServiceMoney;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceJobs\Support\JobPage;
use App\Modules\ServiceMembers\Support\MemberDiscounts;
use App\Modules\ServiceMembers\Support\MemberException;
use App\Modules\ServiceMembers\Support\MemberOrders;
use App\Modules\ServiceMembers\Support\Members;
use App\Modules\ServiceMembers\Support\MemberSavings;
use App\Modules\ServiceMembers\Support\MemberSettings;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Support\Offices;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.16 The provider's own percent, what a member sees before booking, the terms kept with it, the bill to the paisa, the books, and what was saved. Added by hand (batch 48). */
class MemberDiscountTest extends TestCase
{
    use MemberTestSetup, RefreshDatabase;

    public function test_a_provider_types_a_percent_by_its_own_will(): void
    {
        MemberSettings::fake([]);
        $this->asProvider();
        $this->get(route('panel.service_prices.index'))->assertOk()->assertDontSee('name="member_percent"', false);
        $this->put(route('panel.service_prices.members'), ['member_percent' => '5'])->assertSessionHasErrors('member_percent');
        MemberSettings::fake(['provider_off' => 1]);
        $this->get(route('panel.service_prices.index'))->assertOk()->assertSee('name="member_percent"', false)->assertSee('সদস্যপদ এখনো চালু হয়নি');
        foreach (['৫১', '-1', 'abc', '5.555'] as $bad) {
            $this->put(route('panel.service_prices.members'), ['member_percent' => $bad])->assertSessionHasErrors('member_percent');
        }
        $this->put(route('panel.service_prices.members'), ['member_percent' => ['5']])->assertSessionHasErrors('member_percent');
        $this->put(route('panel.service_prices.members'), ['member_percent' => '৭.৫'])->assertSessionHasNoErrors();
        $this->assertSame(750, $this->cool->refresh()->member_bp);
        $this->assertDatabaseHas('audit_logs', ['event' => 'commerce.service.member_off', 'business_id' => $this->cool->business_id]);
        $this->get(route('panel.service_prices.index'))->assertOk()->assertSee('value="৭.৫"', false);
        $this->put(route('panel.service_prices.members'), ['member_percent' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->cool->refresh()->member_bp);

        // HisabDali stops asking: one that stands there can still be taken away, not raised.
        MemberSettings::fake(['provider_off' => 1]);
        $this->gives(500);
        MemberSettings::fake([]);
        $this->expectException(MemberException::class);
        MemberDiscounts::set($this->cool, 600);
    }

    public function test_a_member_sees_what_comes_off_before_booking_and_it_is_kept(): void
    {
        $this->gives(500);
        $url = route('services.book', ['slug' => $this->item->slug, 'district' => 'dhaka', 'upazila' => 'সাভার', 'day' => '2026-12-28', 'slot' => '11-13']);
        // Somebody who is no member reads that members get it, and the fee.
        $this->asBuyer()->get($url)->assertOk()->assertSee('সদস্যদের জন্য মজুরিতে ৫% ছাড়')->assertSee('৳২০.০০ যোগ হয়')->assertDontSee('-m500');
        $row = $this->member();
        // 5% of 500 taka is 25 taka; the fee of 20 taka falls away.
        $this->asBuyer()->get($url)->assertOk()->assertSee('৳২৫.০০ কম লাগবে')->assertSee('HisabDali-র ফি ৳২০.০০ আপনার লাগবে না')->assertDontSee('৳২০.০০ যোগ হয়')->assertSee('50000-x-50000-m500', false)->assertSee('60000-x-60000"', false);
        $this->send(['seen' => [$this->cool->slug => '50000-x-50000-m500']])->assertSessionHasNoErrors();
        $b = ServiceBooking::query()->sole();
        $this->assertSame([500, 0, 2000, (string) $row->getKey()], [$b->term('less_bp'), $b->term('buyer_fee_paisa'), $b->term('member_fee_paisa'), $b->term('member_id')]);
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee('এই কাজের মজুরিতে ৫% ছাড় দেবেন');
        $owner = $this->asProvider();
        Bookings::confirm((string) $this->cool->business_id, $b->number, $owner);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('আপনার দেওয়া ৫% ছাড়');
    }

    public function test_nobody_books_with_less_than_the_page_showed(): void
    {
        $this->gives(1000);
        $this->member();
        $this->gives(500);
        $this->asBuyer();
        $this->send(['seen' => [$this->cool->slug => '50000-x-50000-m1000']])->assertSessionHasErrors(['provider' => __('service_members.errors.moved_off')]);
        $this->send(['seen' => [$this->cool->slug => '50000-x-500001']])->assertSessionHasErrors('provider');
        $this->send(['seen' => [$this->cool->slug => '40000-x-40000-m500']])->assertSessionHasErrors('provider');
        // More than the page showed is no harm; what counts is the percent of the provider, not of the form.
        $this->send(['seen' => [$this->cool->slug => '50000-x-50000-m1']])->assertSessionHasNoErrors();
        $this->assertSame(500, ServiceBooking::query()->sole()->term('less_bp'));
    }

    public function test_the_bill_has_the_discount_on_a_line_of_its_own_to_the_paisa_also_when_the_membership_is_over(): void
    {
        $this->rules(['buyer_fee_on' => 1, 'buyer_fee_paisa' => 2000, 'commission_on' => 1, 'commission_percent' => 10, 'commission_base' => 'labour']);
        $this->gives(333);
        $row = $this->member();
        $b = $this->started();
        // The provider takes it away and the membership ends before the work.
        MemberDiscounts::set($this->cool, null);
        $row->forceFill(['starts_on' => '2026-01-01', 'ends_on' => '2026-12-01'])->save();
        $this->assertNull(Members::of($this->buyer));
        $bill = $this->done($b);
        // 3.33% of 50000 paisa = 1665; 50000 - 1665 = 48335; no fee; 10% of 48335 = 4833.5, rounded 4834.
        $this->assertSame([50000, 1665, 0, 48335, 48335, 4834], [$bill->labour_paisa, $bill->less_paisa, $bill->service_fee_paisa, $bill->total_paisa, $bill->commission_base_paisa, $bill->commission_paisa]);
        $line = $bill->lines()->where('kind', 'less')->sole();
        $this->assertSame([-1665, 'সদস্যদের ছাড় (৩.৩৩%)', 'Discount for members (3.33%)'], [$line->amount_paisa, $line->name_bn, $line->name_en]);
        $this->assertSame($bill->total_paisa, (int) $bill->lines()->sum('amount_paisa'));
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee('সদস্যদের ছাড় (৩.৩৩%)')->assertSee('৳৪৮৩.৩৫');
        $this->get(route('services.booking.bill', $b->number))->assertOk()->assertSee('সদস্যদের ছাড় (৩.৩৩%)');

        // It saved the discount and the fee of 20 taka: 36.65, and cost 600.
        $this->assertSame(['less' => 1665, 'fee' => 2000, 'sum' => 3665, 'bills' => 1], MemberSavings::sum($row));
        $this->assertSame([2000], MemberSavings::rows($row)->map(fn (ServiceBill $r) => (int) $r->member_fee)->all());
        $this->get(route('account.service_membership.show', $row))->assertOk()->assertSee('৳৩৬.৬৫')->assertSee('৳৫৬৩.৩৫ কম বেঁচেছে')->assertSee($b->words());
    }

    public function test_a_quote_shows_what_is_left_and_parts_and_visit_have_no_discount(): void
    {
        $this->rules(['buyer_fee_on' => 1, 'buyer_fee_paisa' => 2000, 'commission_on' => 1, 'commission_percent' => 10, 'commission_base' => 'all']);
        [$item, $p] = $this->visitService();
        $this->gives(1000, $p);
        $this->member();
        $was = $this->item;
        $this->item = $item;
        $b = $this->started(['provider' => $p->slug]);
        $this->item = $was;
        $q = $this->quote($b, [['labour', 'মেরামত', '1', 1000], ['part', 'ক্যাপাসিটর', '2', 350]], ServiceQuote::SENT);
        // Visit 200 + labour 1000 + parts 700 = 1900, less 10% of 1000 = 100.
        $after = JobPage::after($b, $q->load('lines'));
        $this->assertSame([180000, 20000, 0, 0, 10000, 20000], [$after['total'], $after['visit'], $after['base'], $after['fee'], $after['less'], $after['no']]);
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee('৳১,৮০০.০০')->assertSee('আগে থেকে ঠিক করা ছাড় ৳১০০.০০');
        $q->forceFill(['state' => ServiceQuote::APPROVED])->save();
        $bill = $this->done($b);
        $this->assertSame([100000, 70000, 20000, 10000, 180000, 180000, 18000], [$bill->labour_paisa, $bill->parts_paisa, $bill->visit_paisa, $bill->less_paisa, $bill->total_paisa, $bill->commission_base_paisa, $bill->commission_paisa]);
    }

    public function test_the_books_of_the_provider_get_it_as_the_discount_of_the_sale(): void
    {
        $this->seed([UnitSeeder::class, ProductCategorySeeder::class]);
        $this->gives(5000);
        $this->member();
        $b = $this->booking(['quantity' => '2']);
        $owner = $this->asProvider();
        $b = Bookings::confirm((string) $this->cool->business_id, $b->number, $owner)->refresh();
        JobBooks::confirmed($b);
        $b->forceFill(['state' => ServiceBooking::STARTED, 'started_at' => now()])->save();
        $bill = $this->done($b);
        Bills::take($bill, 'cash', 50000, null, (string) Str::uuid(), (string) $owner->getKey());
        $this->freshAccess();
        auth('web')->logout();
        JobBooks::again($this->cool->business, $b->refresh());
        $sale = Voucher::withoutGlobalScope('business')->where('business_id', $this->cool->business_id)->where('voucher_type', 'sale')->sole();
        // 2 x 500 = 1000, half off: 500.
        $this->assertSame([50000, 50000], [(int) $sale->total_paisa, (int) $sale->lines()->withoutGlobalScopes()->sum('discount_paisa')]);
        $income = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->cool->business_id)->where('a.account_type', 'income')->selectRaw('sum(l.credit - l.debit) as n')->value('n');
        $this->assertSame(50000, $income);
        $this->assertSame(['paid', 50000], [$bill->refresh()->state, ServiceMoney::figures($this->cool->business, ServiceMoney::month(null))['own']]);
    }

    public function test_a_free_visit_a_contract_and_another_person_have_none(): void
    {
        $this->gives(1000);
        $row = $this->member();
        $terms = ['buyer_fee_paisa' => 2000];
        $b = $this->booking();
        $this->assertSame(1000, $b->term('less_bp'));
        foreach (['parent_id' => $b->getKey(), 'service_contract_id' => (string) Str::uuid(), 'user_id' => null] as $key => $value) {
            $this->assertSame($terms, Members::terms((clone $b)->forceFill([$key => $value]), $this->cool, $terms));
        }
        $other = User::factory()->create(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->assertSame([0, 2000], [($c = $this->booking(['slot' => '14-16'], $other))->term('less_bp'), $c->term('buyer_fee_paisa')]);
        // At another provider only the fee falls away.
        $d = $this->booking(['provider' => $this->cold->slug]);
        $this->assertSame([0, 0, 2000, (string) $row->getKey()], [$d->term('less_bp'), $d->term('buyer_fee_paisa'), $d->term('member_fee_paisa'), $d->term('member_id')]);
    }

    public function test_an_office_is_a_member_of_its_own(): void
    {
        $this->gives(1000);
        $office = Offices::create($this->buyer, ['name' => 'আলোর পাঠশালা', 'kind' => 'school', 'approval_above_paisa' => null]);
        $this->asBuyer()->get(route('account.service_membership'))->assertOk()->assertSee('আলোর পাঠশালা');
        $this->post(route('account.service_membership.store'), ['seen' => 60000, 'office' => (string) $office->getKey()])->assertSessionHasNoErrors();
        $stranger = User::factory()->create();
        $this->asBuyer($stranger)->post(route('account.service_membership.store'), ['seen' => 60000, 'office' => (string) $office->getKey()])->assertSessionHasErrors('office');
        $row = $this->member($this->buyer, (string) $office->getKey());
        $this->assertNull(Members::of($this->buyer));
        $this->assertTrue(Members::of(null, (string) $office->getKey())->is($row));

        // Work for the office has the discount, whoever asks; the own work has not.
        $place = Offices::savePlace($this->buyer, $office, ['label' => 'মূল ভবন', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address_line' => 'কলেজ রোড, মূল ভবন', 'contact_user_id' => null]);
        $data = $this->fields();
        $b = Bookings::place($this->buyer, $this->item, ['quantity' => 1, 'seen' => '50000-x-50000-m1000', 'office' => ['service_office_id' => $office->getKey(), 'office_place_id' => $place->getKey()]] + $data);
        $this->assertSame([1000, (string) $row->getKey()], [$b->term('less_bp'), $b->term('member_id')]);
        $this->assertSame(0, $this->booking(['slot' => '14-16'])->term('less_bp'));
        $b->forceFill(['state' => ServiceBooking::STARTED, 'started_at' => now()])->save();
        $this->done($b);
        $this->assertSame(5000, MemberSavings::sum($row)['less']);
        $this->asBuyer()->get(route('account.service_membership.show', $row))->assertOk()->assertSee('কোন কাজে কত');
        // Once the office is closed (or they are out of it) its jobs are not theirs to see.
        $office->forceFill(['state' => ServiceOffice::CLOSED, 'closed_at' => now()])->save();
        $this->get(route('account.service_membership.show', $row))->assertOk()->assertDontSee('কোন কাজে কত');
        // Two owners, two memberships: each has one, and the days are their own.
        $this->assertSame('2026-12-27', $this->member()->starts_on->toDateString());
        $this->assertSame(1, MemberOrders::unused($row)['months'] - 10);
        $this->assertTrue(Carbon::parse('2027-12-26')->isSameDay($row->ends_on));
    }
}
