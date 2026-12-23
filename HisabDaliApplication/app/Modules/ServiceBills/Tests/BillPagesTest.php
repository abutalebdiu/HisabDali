<?php

namespace App\Modules\ServiceBills\Tests;

use App\Models\Role;
use App\Models\User;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Models\ServiceSms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.09 The bill on the pages of both sides: taking money at the door, taking it back, letting off, the paper, and who may what. Added by hand (batch 23). */
class BillPagesTest extends TestCase
{
    use BillTestSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $over */
    private function money(array $over = []): array
    {
        return $over + ['amount' => '২০০', 'method' => 'cash', 'reference' => '', 'form_key' => (string) Str::uuid()];
    }

    /** Somebody of the provider's people with just these rights. @param list<string> $keys */
    private function asColleague(array $keys): void
    {
        Role::withoutGlobalScope('business')->where('business_id', $this->cool->business_id)->where('key', 'viewer')->firstOrFail()->syncPermissions($keys);
        $this->signInStaff($this->cool->business, 'viewer');
    }

    public function test_the_provider_writes_the_money_and_the_buyer_sees_it_at_once(): void
    {
        $b = $this->started([], ['commission_bp' => 1000]);
        $this->quote($b, [['part', 'তামার পাইপ', '1.5', 200]]);
        $bill = $this->done($b);
        $this->asProvider();
        $show = route('panel.service_bookings.show', $b->number);
        $this->get($show)->assertOk()->assertSee(__('service_bill.title.work'))->assertSee('তামার পাইপ')->assertSee('৳৮০০.০০')->assertSee(__('service_bill.panel.take_button'))->assertSee(__('service_bill.panel.ours', ['amount' => '৳৫০.০০']));

        $to = route('panel.service_bills.take', $b->number);
        $this->post($to, $this->money(['amount' => '', 'method' => 'card']))->assertSessionHasErrors(['amount', 'method']);
        $this->post($to, $this->money(['amount' => '৮০১']))->assertRedirect($show.'#bill')->assertSessionHasErrors('amount');
        $this->post($to, $form = $this->money(['amount' => '৩০০.৫০', 'method' => 'bkash', 'reference' => 'BK৭৭A']))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post($to, $form)->assertSessionHasNoErrors();
        $this->assertSame([30050, 1], [($bill->refresh())->paid_paisa, $bill->payments()->count()]);
        $payment = $bill->payments()->sole();
        $this->get($show)->assertOk()->assertSee('৳৪৯৯.৫০')->assertSee($payment->reference);

        $page = $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee('৳৩০০.৫০')->assertSee('৳৪৯৯.৫০')->assertSee(__('service_bill.kinds.part'))->assertSee(__('service_bill.buyer.wrong'));
        $page->assertDontSee(__('service_bill.panel.take_button'))->assertDontSee('commission', false);

        $this->asProvider();
        $this->post(route('panel.service_bills.undo', [$b->number, $payment->id]), ['undo_why' => ''])->assertSessionHasErrors('undo_why');
        $this->post(route('panel.service_bills.undo', [$b->number, $payment->id]), ['undo_why' => 'ভুল অঙ্ক'])->assertSessionHasNoErrors();
        $off = route('panel.service_bills.let_off', $b->number);
        $this->post($off, ['off_amount' => '১০০', 'off_why' => '', 'off_left' => 80000])->assertSessionHasErrors('off_why');
        $this->post($off, ['off_amount' => '১০০', 'off_why' => 'পুরোনো ক্রেতা', 'off_left' => 80000])->assertSessionHasNoErrors();
        $this->post($off, ['off_amount' => '১০০', 'off_why' => 'পুরোনো ক্রেতা', 'off_left' => 80000])->assertSessionHasErrors('let_off');
        $this->assertSame([0, 10000, 70000], [($bill->refresh())->paid_paisa, $bill->let_off_paisa, $bill->left()]);
        // The buyer does not read why.
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee('৳৭০০.০০')->assertDontSee('পুরোনো ক্রেতা')->assertDontSee('ভুল অঙ্ক');
    }

    public function test_the_paper_for_both_without_a_whole_number_or_address(): void
    {
        $b = $this->started();
        $bill = $this->done($b);
        Bills::take($bill, 'nagad', 50000, 'NG1', (string) Str::uuid(), null);
        $check = fn ($page) => $page->assertOk()->assertSee($bill->number)->assertSee('কুল কেয়ার')->assertSee('NG1')->assertSee(__('service_bill.states.paid'))->assertSee(__('service_bill.warranty', ['days' => '৭']))
            ->assertDontSee('01755667788')->assertDontSee('০১৭৫৫৬৬৭৭৮৮')->assertDontSee('কলেজ রোড')->assertHeader('Cache-Control', 'no-store, private');
        $check($this->asBuyer()->get(route('services.booking.bill', $b->number)));
        $this->asProvider();
        $check($this->get(route('panel.service_bills.show', $b->number)));
    }

    public function test_nobody_else_gets_near_the_bill(): void
    {
        $b = $this->started();
        $bill = $this->done($b);
        $this->get(route('services.booking.bill', $b->number))->assertRedirect();
        $this->asBuyer(User::factory()->create())->get(route('services.booking.bill', $b->number))->assertNotFound();
        $this->asProvider($this->cold);
        $this->get(route('panel.service_bills.show', $b->number))->assertNotFound();
        $this->post(route('panel.service_bills.take', $b->number), $this->money())->assertNotFound();
        $this->post(route('panel.service_bills.let_off', $b->number), ['off_amount' => '১', 'off_why' => 'কারণ', 'off_left' => 50000])->assertNotFound();

        // A payment of another bill is not taken back through this one.
        $other = $this->started(['provider' => $this->cold->slug]);
        $payment = Bills::take($this->done($other), 'cash', 100, null, (string) Str::uuid(), null);
        $this->asProvider();
        $this->post(route('panel.service_bills.undo', [$b->number, $payment->id]), ['undo_why' => 'ভুল'])->assertNotFound();
        $this->assertSame([0, null], [$bill->refresh()->paid_paisa, $payment->refresh()->undone_at]);
    }

    public function test_each_button_needs_its_own_right(): void
    {
        $b = $this->started();
        $this->done($b);
        $this->asColleague(['commerce.service.booking.view', 'commerce.service.bill.take']);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_bill.panel.take_button'))->assertDontSee(__('service_bill.panel.let_off_sure'));
        $this->post(route('panel.service_bills.let_off', $b->number), ['off_amount' => '১', 'off_why' => 'কারণ', 'off_left' => 50000])->assertForbidden();
        $this->post(route('panel.service_bills.take', $b->number), $this->money())->assertSessionHasNoErrors();
        $this->get(route('panel.seller_dues.index'))->assertForbidden();

        $this->asColleague(['commerce.service.booking.view', 'commerce.service.money.view']);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertDontSee(__('service_bill.panel.take_button'));
        $this->post(route('panel.service_bills.take', $b->number), $this->money())->assertForbidden();
        $this->get(route('panel.seller_dues.index'))->assertOk();
        $this->post(route('panel.seller_dues.pay'), [])->assertForbidden();
    }

    public function test_the_pages_in_english_and_a_bill_of_nothing(): void
    {
        $b = $this->started([], ['commission_bp' => 500, 'buyer_fee_paisa' => 1000]);
        $this->quote($b, [['labour', 'Cleaning', '1', 100]]);
        $this->done($b);
        $free = $this->visited(0);
        $this->done($free);
        $this->buyer->forceFill(['locale' => 'en'])->save();
        app()->setLocale('en');
        foreach ([$b, $free] as $one) {
            $this->asBuyer()->withSession(['locale' => 'en']);
            foreach (['services.booking', 'services.booking.bill'] as $page) {
                $this->get(route($page, $one->number))->assertOk()->assertDontSee('service_bill.')->assertDontSee('service_booking.');
            }
        }
        $this->asBuyer()->get(route('services.booking', $free->number))->assertSee(__('service_bill.nothing', [], 'en'));
        $this->cool->business->owner->forceFill(['locale' => 'en'])->save();
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('Bill of the work')->assertSee(__('service_bill.panel.take_button', [], 'en'))->assertDontSee('service_bill.');
        app()->setLocale('bn');
    }

    public function test_a_late_cancel_shows_as_a_bill_to_both(): void
    {
        $b = $this->booking();
        $b->forceFill(['state' => ServiceBooking::CANCELLED])->save();
        Bills::cancelled($b, 15000);
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_bill.title.cancel'))->assertSee(__('service_bill.buyer.pay_cancel', ['provider' => 'কুল কেয়ার']));
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('৳১৫০.০০')->assertSee(__('service_bill.panel.let_off'));
        $this->get(route('panel.service_bills.show', $b->number))->assertOk()->assertSee(__('service_bill.lines.cancel'))->assertDontSee(__('service_bill.warranty', ['days' => '৭']));
    }

    public function test_the_sms_goes_only_when_the_admin_switched_it_on(): void
    {
        $this->done($this->started());
        $this->assertSame(0, ServiceSms::query()->where('event', 'bill')->count());
        $this->rules(['sms_bill' => 1]);
        $this->done($this->started(['slot' => '16-18']));
        $sms = ServiceSms::query()->where('event', 'bill')->sole();
        $this->assertStringContainsString('৳৫০০.০০', $sms->body);
        $this->assertLessThanOrEqual(3, $sms->segments);
        // A visit that cost nothing, and a cancel, send none.
        $this->done($this->visited(0));
        $b = $this->booking(['slot' => '09-11', 'day' => '2026-12-29']);
        $b->forceFill(['state' => ServiceBooking::CANCELLED])->save();
        Bills::cancelled($b, 15000);
        $this->assertSame(1, ServiceSms::query()->where('event', 'bill')->count());
    }

    public function test_the_copy_of_the_data_has_the_bills_of_each_and_nothing_of_the_other(): void
    {
        $bill = $this->done($this->started());
        Bills::take($bill, 'cash', 10000, null, (string) Str::uuid(), null);
        $rows = fn (array $sets, string $key) => collect($sets['sets'] ?? $sets)->firstWhere('key', $key)['query']->get();
        $own = ExportSets::business($this->cool->business);
        $this->assertCount(1, $rows($own, 'service_bills'));
        $this->assertCount(1, $rows($own, 'service_bill_payments'));
        $this->assertNotContains('user_id', collect($own['sets'])->firstWhere('key', 'service_bills')['columns']);
        $this->assertNotNull(collect($own['sets'])->firstWhere('key', 'seller_ledger_entries'));
        $this->assertCount(0, $rows(ExportSets::business($this->cold->business), 'service_bills'));
        $mine = ExportSets::personal($this->buyer);
        $this->assertCount(1, $rows($mine, 'service_bill_lines'));
        $this->assertCount(0, $rows(ExportSets::personal(User::factory()->create()), 'service_bills'));
        $this->assertNotContains('commission_paisa', collect($mine['sets'] ?? $mine)->firstWhere('key', 'service_bills')['columns']);
    }
}
