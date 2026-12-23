<?php

namespace App\Modules\SalonBills\Tests;

use App\Models\Voucher;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Support\Visits;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonPackages\Models\SalonCard;
use App\Modules\SalonPackages\Models\SalonPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M42.03 The pages of bills, packages and cards: from a visit to the receipt, refusals in words, rights, other people's data, English. Added by hand (batch 26). */
class SalonBillPagesTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
    }

    private function visit(array $lines, array $who = []): Appointment
    {
        return Visits::done(Visits::start(Visits::walkIn($this->salon, $who + ['lines' => $lines, 'key' => (string) Str::uuid()], $this->userId)));
    }

    /** @return array<string, mixed> */
    private function form(array $over = []): array
    {
        return $over + ['form_key' => (string) Str::uuid(), 'services' => [['what' => (string) $this->haircut->getKey(), 'staff_id' => (string) $this->shirin->getKey()], ['what' => '']], 'payments' => [['account_id' => $this->cash, 'amount' => '']]];
    }

    public function test_the_bill_of_a_visit_starts_with_its_services_and_proposes_the_package(): void
    {
        $package = $this->soldPackage();
        $visit = $this->visit([['service_id' => (string) $this->facial->getKey(), 'staff_id' => (string) $this->mitu->getKey()], ['service_id' => (string) $this->haircut->getKey(), 'staff_id' => (string) $this->shirin->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        $lines = $visit->lines()->get();
        $page = $this->get(route('panel.salon_bills.create', ['visit' => $visit->getKey()]))->assertOk()->assertSee('সালমা আক্তার')->assertDontSee('01711223344');
        $this->assertMatchesRegularExpression('/value="p:'.$package->lines[0]->getKey().'"\s+selected/', $page->getContent());

        $form = $this->form(['appointment_id' => (string) $visit->getKey(), 'party_id' => (string) $this->salma->getKey(), 'services' => [
            ['what' => 'p:'.$package->lines[0]->getKey(), 'staff_id' => (string) $this->mitu->getKey(), 'line_id' => (string) $lines[0]->getKey()],
            ['what' => (string) $this->haircut->getKey(), 'staff_id' => (string) $this->shirin->getKey(), 'line_id' => (string) $lines[1]->getKey(), 'price' => '২০০'],
        ]]);
        $this->from(route('panel.salon_bills.create'))->post(route('panel.salon_bills.store'), $form + ['look' => '1'])->assertSessionHas('salon_look', fn ($f) => $f['to_pay'] === 20000 && $f['total'] === 100000);
        $this->assertSame(0, SalonBill::query()->count());
        $this->withSession(['salon_look' => session('salon_look')])->get(route('panel.salon_bills.create', ['visit' => $visit->getKey()]))->assertSee('এখন দিতে হবে');

        $this->post(route('panel.salon_bills.store'), $form)->assertSessionHasNoErrors();
        $bill = SalonBill::query()->sole();
        $this->assertSame([100000, 80000, (string) $visit->getKey()], [$bill->total_paisa, $bill->package_paisa, $bill->appointment_id]);
        $this->assertSame((string) $bill->getKey(), $visit->refresh()->salon_bill_id);
        $this->get(route('panel.salon_bills.create', ['visit' => $visit->getKey()]))->assertRedirect(route('panel.salon_bills.show', $bill));
        // Another try for the same visit, from a page that was still open.
        $this->post(route('panel.salon_bills.store'), ['form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('appointment_id');

        $this->get(route('panel.salon_bills.show', $bill))->assertOk()->assertSee('শিরিন আক্তার')->assertDontSee('01711223344');
        $this->get(route('panel.salon_bills.receipt', $bill))->assertOk()->assertDontSee('শিরিন আক্তার')->assertSee('প্যাকেজে বাকি');
        $this->get(route('panel.salon_bills.receipt', [$bill, 'staff' => 1]))->assertOk()->assertSee('শিরিন আক্তার');
        $this->get(route('panel.salon_bills.index'))->assertOk()->assertSee('সালমা আক্তার');
        $this->get(route('panel.salon_bills.index', ['q' => 'সালমা', 'day' => 'x']))->assertOk()->assertSee('সালমা আক্তার');

        $this->post(route('panel.salon_bills.reverse', $bill), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.salon_bills.reverse', $bill), ['reason' => 'ভুল গ্রাহকের নামে লেখা'])->assertSessionHas('success');
        $this->assertNull($visit->refresh()->salon_bill_id);
        $this->get(route('panel.salon_bills.show', $bill))->assertOk()->assertSee('ভুল গ্রাহকের নামে লেখা');
    }

    public function test_a_new_customer_is_written_and_a_number_of_somebody_else_is_asked_about(): void
    {
        $this->post(route('panel.salon_bills.store'), $this->form(['new_name' => 'রিনা খাতুন', 'new_mobile' => '০১৭১১২২৩৩৯৯']))->assertSessionHasNoErrors();
        $this->assertSame(['রিনা খাতুন', '+8801711223399'], [SalonBill::query()->sole()->party->name, SalonBill::query()->sole()->party->mobile]);

        $this->post(route('panel.salon_bills.store'), $this->form(['new_name' => 'অন্য কেউ', 'new_mobile' => '01711223344']))->assertSessionHasErrors(['new_mobile' => 'এই মোবাইল নম্বরে আগে থেকেই "সালমা আক্তার" নামে একজন আছেন। তাঁকে তালিকা থেকে বেছে নিন, অথবা নম্বরটা দেখে নিন।']);
        $this->post(route('panel.salon_bills.store'), $this->form(['new_name' => 'রিনা']))->assertSessionHasNoErrors();
        $this->assertSame(1, SalonBill::query()->where('customer_name', 'রিনা')->whereNull('party_id')->count());
        $this->get(route('panel.salon_bills.create', ['q' => '২২৩৩৪৪']))->assertOk()->assertSee('সালমা আক্তার')->assertDontSee('01711223344')->assertDontSee('1711223344');
        $this->post(route('panel.salon_bills.store'), $this->form(['services' => []]))->assertSessionHasErrors('services');
        $this->post(route('panel.salon_bills.store'), $this->form(['services' => [['what' => (string) $this->haircut->getKey(), 'price' => '300']]]))->assertSessionHasErrors('services.0.price');
    }

    public function test_packages_and_cards_through_the_pages(): void
    {
        $plan = $this->packagePlan();
        $this->get(route('panel.salon_packages.sell', ['plan' => $plan->getKey()]))->assertOk()->assertDontSee('01711223344');
        $this->post(route('panel.salon_packages.sell.store'), ['form_key' => (string) Str::uuid(), 'plan_id' => (string) $plan->getKey()])->assertSessionHasErrors('party_id');
        $this->post(route('panel.salon_packages.sell.store'), ['form_key' => (string) Str::uuid(), 'plan_id' => (string) $plan->getKey(), 'party_id' => (string) $this->salma->getKey(), 'payments' => [['account_id' => $this->cash, 'amount' => '৩,০০০']]])->assertSessionHasNoErrors();
        $package = SalonPackage::query()->sole();
        $this->assertSame([300000, 500000], [$this->balance('1010'), $this->balance('1100', (string) $this->salma->getKey())]);

        $this->get(route('panel.salon_packages.index'))->assertOk()->assertSee('সালমা আক্তার')->assertSee('৮,০০০')->assertDontSee('দুটো না মিললে');
        $this->get(route('panel.salon_packages.show', $package))->assertOk();
        $this->get(route('panel.salon_packages.print', $package))->assertOk()->assertSee('সালমা আক্তার');
        $this->post(route('panel.salon_packages.longer', $package), ['ends_on' => '2027-12-31'])->assertSessionHas('success');
        $this->post(route('panel.salon_packages.income', $package))->assertSessionHas('error');
        $this->post(route('panel.salon_packages.back', $package), ['back' => '৩০০০', 'off_due' => '৫০০০', 'account_id' => $this->cash, 'reason' => 'শহর বদল'])->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 0], [$this->balance('1010'), $this->balance('1100', (string) $this->salma->getKey()), $this->balance('2160')]);
        $this->get(route('panel.salon_packages.show', $package))->assertOk()->assertSee('শহর বদল');
        $this->post(route('panel.salon_packages.undo', $package), ['reason' => 'ফেরত দেওয়া হয়নি'])->assertSessionHas('success');
        $this->assertSame(SalonPackage::RUNNING, $package->refresh()->state);

        $gold = $this->cardPlan();
        $this->post(route('panel.salon_packages.sell.store'), ['form_key' => (string) Str::uuid(), 'plan_id' => (string) $gold->getKey(), 'party_id' => (string) $this->salma->getKey(), 'payments' => [['account_id' => $this->cash, 'amount' => '']]])->assertSessionHasNoErrors();
        $card = SalonCard::query()->sole();
        $this->get(route('panel.salon_packages.cards.index', ['q' => '২৬০০০০০১']))->assertOk()->assertSee('সালমা আক্তার');
        $this->get(route('panel.salon_packages.cards.show', $card))->assertOk();
        $this->get(route('panel.salon_packages.cards.print', $card))->assertOk()->assertSee('<svg', false)->assertSee('26000001');
        $this->get(route('panel.salon_packages.sell', ['party' => $this->salma->getKey()]))->assertOk()->assertSee('নবায়ন');
        $this->get(route('panel.salon_bills.create', ['party' => $this->salma->getKey()]))->assertOk()->assertSee('কার্ডের ছাড় দিন');
        // The tick was taken off on the page.
        $this->post(route('panel.salon_bills.store'), $this->form(['party_id' => (string) $this->salma->getKey(), 'card_box' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(20000, SalonBill::query()->sole()->total_paisa);
        $this->post(route('panel.salon_packages.cards.cancel', $card), ['back' => '0', 'reason' => 'হারিয়ে গেছে'])->assertSessionHas('success');
        $this->post(route('panel.salon_packages.cards.undo', $card), ['reason' => 'কার্ড পাওয়া গেছে'])->assertSessionHas('success');
        $this->assertSame(SalonCard::OPEN, $card->refresh()->state);
    }

    public function test_rights_of_a_clerk_and_a_viewer(): void
    {
        $package = $this->soldPackage();
        $bill = $this->bill([['service_id' => $this->haircut->getKey()]]);
        $this->asSalonStaff('data_entry');
        $this->get(route('panel.salon_bills.create'))->assertOk();
        $this->post(route('panel.salon_bills.store'), $this->form())->assertSessionHasNoErrors();
        $this->get(route('panel.salon_packages.sell'))->assertOk();
        $this->post(route('panel.salon_packages.back', $package), ['back' => '1', 'reason' => 'x'])->assertForbidden();
        $this->post(route('panel.salon_bills.reverse', $bill), ['reason' => 'আমি বাতিল করতে চাই'])->assertForbidden();

        $this->asSalonStaff('viewer');
        $this->get(route('panel.salon_bills.index'))->assertOk();
        $this->get(route('panel.salon_bills.create'))->assertForbidden();
        $this->post(route('panel.salon_bills.store'), $this->form())->assertForbidden();
        $this->get(route('panel.salon_packages.sell'))->assertForbidden();
        $this->post(route('panel.salon_bills.staff.line', $bill->lines[0]), ['staff_id' => (string) $this->shirin->getKey()])->assertForbidden();
    }

    public function test_another_salon_sees_and_uses_nothing_of_it(): void
    {
        $package = $this->soldPackage();
        $card = $this->soldCard();
        $bill = $this->bill([['service_id' => $this->haircut->getKey()]]);
        ['business' => $other] = $this->signInOwner('salon');

        foreach ([route('panel.salon_bills.show', $bill), route('panel.salon_bills.receipt', $bill), route('panel.salon_packages.show', $package), route('panel.salon_packages.cards.show', $card), route('panel.salon_packages.cards.print', $card)] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post(route('panel.salon_bills.staff.line', $bill->lines[0]), ['staff_id' => ''])->assertNotFound();
        $this->post(route('panel.salon_bills.staff.adopt', $bill->voucher_id), ['staff' => ['x' => (string) $this->shirin->getKey()]])->assertNotFound();
        $this->post(route('panel.salon_bills.store'), $this->form())->assertSessionHasErrors('payments.0.account_id');
        $this->cash = (string) SalesBook::cashAccountId($other);
        $this->post(route('panel.salon_bills.store'), $this->form())->assertSessionHasErrors('services.0.service_id');
        $this->post(route('panel.salon_bills.store'), $this->form(['party_id' => (string) $this->salma->getKey()]))->assertSessionHasErrors('party_id');
        $this->get(route('panel.salon_bills.create', ['party' => $this->salma->getKey(), 'q' => 'সালমা']))->assertOk()->assertDontSee('সালমা আক্তার');
        $this->assertSame(0, Voucher::query()->withoutGlobalScope('business')->where('business_id', $other->getKey())->where('voucher_type', 'sale')->count());
    }

    public function test_every_page_in_english_without_a_missing_word(): void
    {
        $package = $this->soldPackage();
        $card = $this->soldCard();
        $bill = $this->bill([['package_line_id' => $package->lines[0]->getKey()], ['service_id' => $this->haircut->getKey(), 'staff_id' => $this->shirin->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        $this->withSession(['locale' => 'en']);

        foreach ([
            route('panel.salon_bills.index'), route('panel.salon_bills.create', ['party' => $this->salma->getKey()]), route('panel.salon_bills.create', ['q' => 'zzzz']), route('panel.salon_bills.staff.index'), route('panel.salon_bills.show', $bill), route('panel.salon_bills.receipt', $bill),
            route('panel.salon_packages.index'), route('panel.salon_packages.index', ['show' => 'over']), route('panel.salon_packages.sell'), route('panel.salon_packages.show', $package), route('panel.salon_packages.print', $package),
            route('panel.salon_packages.cards.index'), route('panel.salon_packages.cards.show', $card), route('panel.salon_packages.cards.print', $card), route('panel.salon_plans.index'), route('panel.salon_plans.create', ['kind' => 'card']), route('panel.salon_plans.edit', $package->plan_id),
        ] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(salon_bills|salon_packages|salon_plans|salon_services|pos|ui)\.[a-z_]+(\.[a-z_]+)*\b(?!\.(css|js))/', strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html)), $url);
        }
    }

    public function test_both_languages_have_the_same_words(): void
    {
        foreach (['SalonBills/lang/%s/salon_bills.php', 'SalonPackages/lang/%s/salon_packages.php', 'SalonPackages/lang/%s/salon_plans.php'] as $file) {
            [$bn, $en] = array_map(fn ($l) => \Illuminate\Support\Arr::dot(require app_path('Modules/'.sprintf($file, $l))), ['bn', 'en']);
            $this->assertSame([], array_diff(array_keys($bn), array_keys($en)));
            $this->assertSame([], array_diff(array_keys($en), array_keys($bn)));

            foreach ($bn as $key => $words) {
                preg_match_all('/:[a-z_]+/', $words, $a);
                preg_match_all('/:[a-z_]+/', $en[$key], $b);
                $this->assertEqualsCanonicalizing($a[0], $b[0], $key);
                $this->assertStringNotContainsString('—', $words.$en[$key]);
            }
        }
    }

    public function test_only_while_the_salon_module_is_on(): void
    {
        $this->salonModule('M42', false);
        $this->assertNotSame(200, $this->get(route('panel.salon_bills.index'))->getStatusCode());
        $this->assertNotSame(200, $this->get(route('panel.salon_packages.index'))->getStatusCode());
        $this->assertSame(0, Bills::query($this->salon)->count());
    }
}
