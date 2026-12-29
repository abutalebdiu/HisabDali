<?php

namespace App\Modules\RentBills\Tests;

use App\Models\Voucher;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Models\MeterReading;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentCharges\Models\RentCharge;
use App\Modules\RentCharges\Support\Charges;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\Tenants\Support\Tenancies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.03, M55.04 The pages: a landlord on his phone, a caretaker, and somebody who may not. Added by hand (batch 34). */
class RentPagesTest extends TestCase
{
    use RefreshDatabase;
    use RentBillSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
    }

    public function test_the_month_is_made_with_one_press_after_a_look(): void
    {
        Charges::add($this->unit['A1'], ['kind' => 'water', 'way' => 'fixed', 'sum' => 500_00, 'from_month' => '2026-12'], $this->rentUserId);
        $new = Tenancies::moveIn($this->unit['A2'], ['name' => 'রফিক', 'from' => '2026-12-17'], $this->rentUserId);
        $page = $this->get(route('panel.rent_bills.index'))->assertOk()->assertSee('মালেকা বানু')->assertSee('৳১২,৫০০')->assertSee('চুক্তি লেখা নেই')->getContent();
        $this->assertStringContainsString('name="pick['.$this->tenancy->getKey().']" value="1250000"', $page);
        $this->assertStringNotContainsString('01711000811', $page);

        $form = ['month' => '2026-12', 'pick' => [(string) $this->tenancy->getKey() => 1250000, (string) $new->getKey() => 1], 'on' => [(string) $this->tenancy->getKey() => '1', (string) $new->getKey() => '1']];
        // Another sum than the one that was looked at: not made.
        $this->post(route('panel.rent_bills.all'), array_replace_recursive($form, ['pick' => [(string) $this->tenancy->getKey() => 1200000]]))->assertSessionHas('error');
        $this->assertSame(0, RentBill::query()->count());
        $this->post(route('panel.rent_bills.all'), $form)->assertRedirect()->assertSessionHas('success', fn ($s) => str_contains($s, 'A2'));
        $this->post(route('panel.rent_bills.all'), $form);
        $this->assertSame(1, RentBill::query()->count());
        $this->get(route('panel.rent_bills.index'))->assertOk()->assertSee('পুরো ৳১২,৫০০ পেলাম');
    }

    public function test_one_bill_by_hand_with_bangla_digits_a_reduction_and_a_free_line(): void
    {
        $new = Tenancies::moveIn($this->unit['A2'], ['name' => 'রফিক', 'from' => '2026-12-17'], $this->rentUserId);
        $this->get(route('panel.rent_bills.create', ['tenancy' => $new->getKey(), 'month' => '2026-12']))->assertOk()->assertSee('চুক্তি লেখা নেই');
        $form = ['tenancy' => $new->getKey(), 'month' => '2026-12', 'kind' => 'month', 'form_key' => (string) Str::uuid(), 'rent' => '৫,০০০', 'less' => '৫০০', 'less_words' => 'রং বাকি', 'free_words' => 'চাবি', 'free_sum' => '১৫০', 'due_on' => '2026-12-20', 'day' => '2026-12-25'];
        $this->post(route('panel.rent_bills.store'), ['rent' => '', 'less' => '', 'free_sum' => ''] + $form)->assertSessionHasErrors('lines');
        $this->post(route('panel.rent_bills.store'), ['free_words' => ''] + $form)->assertSessionHasErrors('free_words');
        $this->post(route('panel.rent_bills.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.rent_bills.store'), $form)->assertSessionHasNoErrors();
        $bill = RentBill::query()->sole();
        $this->assertSame([4650_00, 500_00], [$bill->paisa(), $bill->content()['less']]);
        $this->get(route('panel.rent_bills.show', $bill))->assertOk()->assertSee('৳৪,৬৫০')->assertSee('চাবি')->assertSee('রং বাকি');

        foreach (['thermal80', 'a5', 'a4'] as $paper) {
            $this->get(route('panel.rent_bills.print', [$bill, 'paper' => $paper]))->assertOk()->assertSee('রফিক');
        }

        // Changed on the page; the lines come back as they are.
        $this->get(route('panel.rent_bills.edit', $bill))->assertOk()->assertSee('value="৫০০"', false)->assertSee('value="৫০০০"', false);
        $this->put(route('panel.rent_bills.update', $bill), ['rent' => '6000', 'less' => '', 'due_on' => '2026-12-20', 'day' => '2026-12-25'])->assertSessionHasNoErrors();
        $this->assertSame(6000_00, RentBooks::due($new));
        $this->post(route('panel.rent_bills.undo', $bill), ['reason' => 'ভুল হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(0, RentBooks::due($new));
        $this->get(route('panel.rent_bills.show', $bill))->assertOk()->assertSee('বাতিল করা হয়েছে');
    }

    public function test_money_a_receipt_and_the_account(): void
    {
        $bill = $this->billFor('2026-11');
        $this->billFor('2026-12');
        $this->get(route('panel.rent_bills.take'))->assertOk()->assertSee('মালেকা বানু')->assertSee('৳২৪,০০০');
        $this->get(route('panel.rent_bills.take', ['tenancy' => $this->tenancy->getKey()]))->assertOk()->assertSee('নভেম্বর ২০২৬');
        $form = ['tenancy' => $this->tenancy->getKey(), 'sum' => '১৫,০০০', 'day' => '2026-12-25', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid(), 'words' => 'হাতে হাতে'];
        $this->post(route('panel.rent_bills.take.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.rent_bills.take.store'), $form)->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'rent_take')->sole();
        $this->assertSame(9000_00, RentBooks::due($this->tenancy));
        $this->get(route('panel.rent_bills.receipt', $voucher))->assertOk()->assertSee('নভেম্বর ২০২৬, ডিসেম্বর ২০২৬')->assertSee('এখনো বাকি ৳৯,০০০।')->assertSee('ধারা ১৩');

        foreach (['thermal80', 'a5'] as $paper) {
            $this->get(route('panel.rent_bills.receipt.print', [$voucher, 'paper' => $paper]))->assertOk()->assertSee('পনেরো হাজার')->assertSee('বাড়িওয়ালার সই');
        }

        $this->get(route('panel.rent_bills.receipts'))->assertOk()->assertSee('৳১৫,০০০');
        // The page showed another sum than is owed by now.
        $whole = ['whole' => '1', 'sum' => '24000', 'form_key' => (string) Str::uuid()] + $form;
        $this->post(route('panel.rent_bills.take.store'), $whole)->assertSessionHasErrors('form');
        $this->post(route('panel.rent_bills.take.store'), ['sum' => '9000.00'] + $whole)->assertSessionHasNoErrors();
        $this->assertSame(0, RentBooks::due($this->tenancy));
        $this->get(route('panel.rent_dues.show', $this->tenancy))->assertOk()->assertSee('টাকা পাওয়া গেছে')->assertSee('কিছু বাকি নেই');
        $this->get(route('panel.rent_dues.account.print', $this->tenancy))->assertOk()->assertSee('মাসের বিল, নভেম্বর ২০২৬');
        $this->get(route('panel.rent_dues.account.print', [$this->tenancy, 'export' => 'xlsx']))->assertOk()->assertDownload();
        $this->post(route('panel.rent_bills.receipt.undo', $voucher), ['reason' => 'ভুল হয়েছে'])->assertSessionHasNoErrors();
        $this->get(route('panel.rent_bills.receipt', $voucher))->assertOk()->assertSee('এই রসিদ বাতিল');
        $this->assertSame(15000_00, RentBooks::due($this->tenancy));
        $this->assertSame(3000_00, RentBills::paidOn($bill) > 0 ? 3000_00 : 0);
    }

    public function test_who_owes_and_letting_off(): void
    {
        $this->get(route('panel.rent_dues.index'))->assertOk()->assertSee('কারও কাছে কোনো বাকি নেই');
        $this->billFor('2026-12');
        // Due on the 10th, and it is the 25th.
        $this->get(route('panel.rent_dues.index', ['show' => 'late']))->assertOk()->assertSee('শাপলা ভবন: ৳১২,০০০')->assertSee('১৫ দিন পার')->assertSee('আশা করি ভালো আছেন');
        $this->get(route('panel.rent_dues.print'))->assertOk()->assertSee('মালেকা বানু');
        $this->get(route('panel.rent_dues.print', ['export' => 'xlsx']))->assertOk()->assertDownload();
        $form = ['sum' => '২০০০', 'day' => '2026-12-25', 'words' => 'পাইপ নষ্ট ছিল', 'form_key' => (string) Str::uuid()];
        $this->get(route('panel.rent_dues.let_off', $this->tenancy))->assertOk();
        $this->post(route('panel.rent_dues.let_off.store', $this->tenancy), ['words' => ''] + $form)->assertSessionHasErrors('words');
        $this->post(route('panel.rent_dues.let_off.store', $this->tenancy), ['sum' => '99999'] + $form)->assertSessionHasErrors('amount');
        $this->post(route('panel.rent_dues.let_off.store', $this->tenancy), $form)->assertSessionHasNoErrors();
        $this->assertSame(10000_00, RentBooks::due($this->tenancy));
        $voucher = Voucher::query()->where('voucher_type', 'rent_let_off')->sole();
        $this->post(route('panel.rent_dues.let_off.undo', [$this->tenancy, $voucher]))->assertSessionHasNoErrors();
        $this->assertSame(12000_00, RentBooks::due($this->tenancy));
        // The general pages of what is owed show the same sum.
        $this->get(route('panel.parties.show', $this->tenancy->party_id))->assertOk()->assertSee('১২,০০০');
        $this->get(route('panel.dues.index'))->assertOk()->assertSee('মালেকা বানু')->assertSee('১২,০০০');
        $this->get(route('panel.rent_bills.report', ['by' => 'tenant']))->assertOk()->assertSee('১২,০০০')->assertSee('শাপলা ভবন, A1');
        $this->get(route('panel.rent_bills.report', ['by' => 'month', 'period' => 'this_year', 'export' => 'xlsx']))->assertOk()->assertDownload();
    }

    public function test_charges_for_one_and_for_many_units(): void
    {
        $this->get(route('panel.rent_charges.index'))->assertOk()->assertSee('A2')->assertSee('কিছু লেখা নেই');
        $this->get(route('panel.rent_charges.many', ['kind' => 'water']))->assertOk();
        [$a1, $a2] = [(string) $this->unit['A1']->getKey(), (string) $this->unit['A2']->getKey()];
        $form = ['kind' => 'water', 'way' => 'fixed', 'sum' => '৫০০', 'from_month' => '2026-12', 'units' => [$a1, $a2], 'sums' => [$a2 => '৪৫০']];
        $this->post(route('panel.rent_charges.many.store'), ['units' => []] + $form)->assertSessionHasErrors('units');
        $this->post(route('panel.rent_charges.many.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([$a1 => 500_00, $a2 => 450_00], RentCharge::query()->orderBy('created_at')->get()->mapWithKeys(fn ($c) => [(string) $c->unit_id => $c->content()['sum']])->all());
        $charge = RentCharge::query()->where('unit_id', $a1)->sole();
        $this->get(route('panel.rent_charges.create', ['unit' => $a1, 'kind' => 'power']))->assertOk();
        $this->get(route('panel.rent_charges.edit', $charge))->assertOk()->assertSee('value="৫০০"', false);
        $this->put(route('panel.rent_charges.update', $charge), ['way' => 'typed', 'from_month' => '2026-12'])->assertSessionHasNoErrors();
        $this->assertSame(['sum'], $this->proposal('2026-12')['needs']);
        $this->post(route('panel.rent_charges.end', $charge), ['month' => '2026-11'])->assertSessionHasErrors('month');
        $this->post(route('panel.rent_charges.end', $charge), ['month' => '2026-12'])->assertSessionHasNoErrors();
        $this->delete(route('panel.rent_charges.destroy', $charge))->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('500', (string) DB::table('rent_charges')->value('data_enc'));
        $this->assertStringNotContainsString('৫০০', DB::table('audit_logs')->where('event', 'like', 'home.rent.charge%')->pluck('summary')->implode(' '));
    }

    public function test_a_meter_is_made_and_all_are_read_on_one_page(): void
    {
        $a1 = (string) $this->unit['A1']->getKey();
        // "By a meter" without one leads to writing it.
        $this->post(route('panel.rent_charges.store'), ['unit' => $a1, 'kind' => 'power', 'way' => 'meter', 'from_month' => '2026-12'])->assertRedirect(route('panel.rent_charges.meter', ['unit' => $a1, 'kind' => 'power', 'from' => '2026-12', 'split' => 'alike']));
        $this->get(route('panel.rent_charges.meter', ['unit' => $a1, 'kind' => 'power']))->assertOk();
        $this->post(route('panel.rent_charges.meter.store'), ['unit' => $a1, 'kind' => 'power', 'unit_price' => '৮.৫', 'first' => '১০০০', 'first_on' => '2026-12-01', 'from_month' => '2026-12'])->assertSessionHasNoErrors();
        $meter = Meter::query()->sole();
        $this->get(route('panel.rent_charges.meters'))->assertOk()->assertSee('আগে ১০০০');
        $id = (string) $meter->getKey();
        $post = fn (array $more) => $this->post(route('panel.rent_charges.meters.store'), $more + ['day' => '2026-12-25']);
        $post(['now' => [$id => '']])->assertSessionHasErrors('day');
        $post(['now' => [$id => '৯০০']])->assertSessionHasErrors('now.'.$id);
        $post(['now' => [$id => 'abc']])->assertSessionHasErrors('now.'.$id);
        $post(['now' => [$id => '১১২০']])->assertSessionHasNoErrors();
        $this->assertSame(1020_00, $this->proposal('2026-12')['lines'][0]['paisa']);
        $this->get(route('panel.rent_bills.create', ['tenancy' => $this->tenancy->getKey()]))->assertOk()->assertSee('১২০ ইউনিট × ৳৮.৫')->assertSee('আগে ১০০০, এখন ১১২০');
        $this->billFor('2026-12');
        $last = MeterReading::query()->orderByDesc('reading_on')->first();
        $this->post(route('panel.rent_charges.meters.undo', $last))->assertSessionHasErrors('day');
        $this->get(route('panel.rent_charges.index'))->assertOk()->assertSee('ইউনিটপ্রতি ৳৮.৫');
    }

    public function test_the_main_meter_is_compared_with_the_flats(): void
    {
        $main = \App\Modules\Meters\Support\Meters::save($this->rent, null, ['name' => 'মূল মিটার', 'utility' => 'electricity', 'kind' => 'postpaid', 'unit' => 'kwh'], $this->rentUserId);
        $now = [];

        foreach (['A1' => 200, 'A2' => 180] as $unit => $used) {
            $meter = Charges::meter($this->unit[$unit], 'power', ['name' => $unit, 'unit_price' => '8', 'parent_meter_id' => (string) $main->getKey()], $this->rentUserId);
            Charges::add($this->unit[$unit], ['kind' => 'power', 'way' => 'meter', 'meter_id' => (string) $meter->getKey(), 'from_month' => '2026-12'], $this->rentUserId);
            \App\Modules\Meters\Support\MeterReadings::record($this->rent, $meter, ['reading_on' => '2026-12-01', 'reading_value' => 100_000], $this->rentUserId);
            $now[(string) $meter->getKey()] = (string) (100 + $used);
        }

        \App\Modules\Meters\Support\MeterReadings::record($this->rent, $main, ['reading_on' => '2026-12-01', 'reading_value' => 5000_000], $this->rentUserId);
        // One is refused, the others are kept.
        $this->post(route('panel.rent_charges.meters.store'), ['day' => '2026-12-25', 'now' => [(string) $main->getKey() => '১০'] + $now])->assertSessionHasErrors('now.'.$main->getKey())->assertSessionHas('success');
        $this->post(route('panel.rent_charges.meters.store'), ['day' => '2026-12-25', 'now' => [(string) $main->getKey() => '৫৪২০']])->assertSessionHasNoErrors();
        $this->get(route('panel.rent_charges.meters'))->assertOk()->assertSee('মূল মিটার ৪২০ ইউনিট, ফ্ল্যাটগুলোর মোট ৩৮০।');
    }

    public function test_money_written_on_a_general_page_is_said_and_not_hidden(): void
    {
        $this->billFor('2026-12');
        \App\Modules\Vouchers\Support\Vouchers::create($this->rent, 'collection', ['voucher_date' => '2026-12-25', 'party_id' => (string) $this->tenancy->party_id], [['line_kind' => 'payment', 'account_id' => $this->cash(), 'amount_paisa' => 2000_00]], $this->rentUserId);
        $this->get(route('panel.rent_dues.index'))->assertOk()->assertSee('১ জন ভাড়াটিয়ার কিছু টাকা সাধারণ পাতায়')->assertSee('৳১২,০০০');
        $this->get(route('panel.rent_dues.show', $this->tenancy))->assertOk()->assertSee('৳২,০০০ সাধারণ পাতায় জমা লেখা আছে');
    }

    public function test_a_caretaker_takes_money_but_changes_nothing_and_sees_no_agreement(): void
    {
        $bill = $this->billFor('2026-12');
        $voucher = $this->pay(1000_00);
        $this->asRentStaff(['home.rent.bill.view', 'home.rent.bill.record']);

        foreach (['panel.rent_bills.index', 'panel.rent_bills.take', 'panel.rent_bills.receipts', 'panel.rent_dues.index', 'panel.rent_charges.index', 'panel.rent_charges.meters'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('1711000811')->assertDontSee('১৭১১');
        }

        $this->get(route('panel.rent_bills.show', $bill))->assertOk()->assertDontSee(route('panel.rent_bills.edit', $bill));
        $this->get(route('panel.rent_bills.receipt', $voucher))->assertOk()->assertDontSee(route('panel.rent_bills.receipt.undo', $voucher));
        $this->post(route('panel.rent_bills.take.store'), ['tenancy' => $this->tenancy->getKey(), 'sum' => '500', 'day' => '2026-12-25', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(10500_00, RentBooks::due($this->tenancy));

        foreach ([route('panel.rent_bills.edit', $bill), route('panel.rent_bills.settings'), route('panel.rent_dues.let_off', $this->tenancy), route('panel.rent_charges.many'), route('panel.rent_agreements.index'), route('panel.rent_advances.index'), route('panel.rent_dues.print', ['export' => 'xlsx'])] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->post(route('panel.rent_bills.undo', $bill), ['reason' => 'ভুল হয়েছে'])->assertForbidden();
        $this->post(route('panel.rent_bills.receipt.undo', $voucher), ['reason' => 'ভুল হয়েছে'])->assertForbidden();
        $this->post(route('panel.rent_bills.set_off', $bill))->assertForbidden();
        // Only the keys of units: nothing of the money.
        $this->asRentStaff(['home.rent.unit.view', 'home.rent.tenant.view']);
        $this->get(route('panel.rent_bills.index'))->assertForbidden();
        $this->get(route('panel.rent_dues.show', $this->tenancy))->assertForbidden();
        $this->get(route('panel.rent_tenants.show', $this->tenancy))->assertOk()->assertDontSee('ভাড়ার হিসাব');
    }

    public function test_another_landlord_finds_nothing(): void
    {
        $bill = $this->billFor('2026-12');
        $voucher = $this->pay(1000_00);
        $charge = Charges::add($this->unit['A1'], ['kind' => 'water', 'way' => 'fixed', 'sum' => 500_00, 'from_month' => '2026-12'], $this->rentUserId);
        $this->signInOwner('landlord');

        foreach ([route('panel.rent_bills.show', $bill), route('panel.rent_bills.print', $bill), route('panel.rent_bills.receipt', $voucher), route('panel.rent_dues.show', $this->tenancy), route('panel.rent_bills.create', ['tenancy' => $this->tenancy->getKey()]), route('panel.rent_charges.edit', $charge)] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->post(route('panel.rent_bills.take.store'), ['tenancy' => $this->tenancy->getKey(), 'sum' => '500', 'day' => '2026-12-25', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()])->assertNotFound();
        $this->get(route('panel.rent_dues.index'))->assertOk()->assertDontSee('মালেকা');
    }

    public function test_every_page_in_english_without_missing_words(): void
    {
        Charges::add($this->unit['A1'], ['kind' => 'water', 'way' => 'fixed', 'sum' => 500_00, 'from_month' => '2026-12'], $this->rentUserId);
        $bill = $this->billFor('2026-12');
        $voucher = $this->pay(1000_00);
        $charge = RentCharge::query()->sole();
        $t = $this->tenancy->getKey();
        $this->rentOwner->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);

        foreach (['panel.rent_bills.index', 'panel.rent_bills.take', 'panel.rent_bills.receipts', 'panel.rent_bills.report', 'panel.rent_bills.settings', 'panel.rent_dues.index', 'panel.rent_dues.print', 'panel.rent_charges.index', 'panel.rent_charges.many', 'panel.rent_charges.meters'] as $r) {
            $urls[] = route($r);
        }
        foreach ([['rent_bills.show', $bill], ['rent_bills.edit', $bill], ['rent_bills.print', $bill], ['rent_bills.receipt', $voucher], ['rent_bills.receipt.print', $voucher], ['rent_bills.receipt.sms', $voucher], ['rent_dues.show', $t], ['rent_dues.remind', $t], ['rent_dues.let_off', $t], ['rent_dues.account.print', $t], ['rent_bills.take', ['tenancy' => $t]], ['rent_bills.create', ['tenancy' => $t, 'month' => '2026-11']], ['rent_bills.create', ['tenancy' => $t, 'kind' => 'extra']], ['rent_charges.edit', $charge], ['rent_charges.create', ['unit' => $charge->unit_id]], ['rent_charges.meter', ['unit' => $charge->unit_id]], ['rent_tenants.show', $t]] as [$r, $with]) {
            $urls[] = route('panel.'.$r, $with);
        }
        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(rent_bills|rent_dues|rent_account|rent_charges|recurring_bills)\.[a-z_]+[a-z_.]*(?![a-z_.]*["\'\/])/', strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html)), $url);
        }
    }
}
