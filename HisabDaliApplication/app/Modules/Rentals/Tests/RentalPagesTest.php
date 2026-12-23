<?php

namespace App\Modules\Rentals\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Support\Charges;
use App\Modules\Rentals\Support\Profit;
use App\Modules\Rentals\Support\Rates;
use App\Modules\Rentals\Support\RentalBooks;
use App\Modules\Rentals\Support\Rentals;
use App\Modules\Rentals\Support\RentalSettings;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M39.01, M39.03 The pages of renting out as people use them. Added by hand (batch 24). */
class RentalPagesTest extends TestCase
{
    use RefreshDatabase;
    use RentalTestSetup;

    public function test_from_an_empty_page_to_a_finished_rental_with_bangla_digits(): void
    {
        $this->get(route('panel.rentals.index'))->assertOk()->assertSee(__('rentals.none'));
        $this->put(route('panel.rentals.rates.save', 'usual'), ['day' => '৪,৫০০', 'hour' => '৫০০', 'day_km' => '১০০', 'extra_km' => '২০.৫০', 'deposit' => '৩০০০'])->assertSessionHasNoErrors();
        $this->assertSame([450000, 100, 2050], array_values(array_intersect_key(Rates::for((string) $this->business->getKey(), (string) $this->car->getKey()), ['day_paisa' => 1, 'day_km' => 1, 'extra_km_paisa' => 1])));

        $times = ['from_at' => '2026-12-24T09:00', 'to_at' => '2026-12-25T09:00'];
        $this->get(route('panel.rentals.create'))->assertOk();
        $this->get(route('panel.rentals.create', $times))->assertOk()->assertSee('৳৪,৫০০')->assertSee('asset='.$this->car->getKey(), false);
        $this->get(route('panel.rentals.create', $times + ['asset' => $this->car->getKey()]))->assertOk()->assertSee('value="৪৫০০"', false)->assertSee('value="৩০০০"', false);
        $this->get(route('panel.rentals.create', ['from_at' => '2026-12-25T09:00', 'to_at' => '2026-12-24T09:00']))->assertOk()->assertSee(__('rentals.errors.time_order'));

        $form = $times + ['asset_id' => (string) $this->car->getKey(), 'unit' => 'day', 'rate' => '৪,৫০০', 'units' => '', 'fuel_by' => 'customer', 'name' => 'করিম', 'mobile' => '০১৭১১০০০০০৯', 'advance' => '১০০০', 'deposit' => '৩০০০', 'papers_seen' => '1', 'key' => (string) Str::uuid()];
        $this->post(route('panel.rentals.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.rentals.store'), $form)->assertSessionHasNoErrors();
        $rental = Rental::query()->sole();
        $this->assertSame([450000, 100000, 300000], [$rental->rent_paisa, $rental->advance_asked_paisa, $rental->deposit_asked_paisa]);
        $this->assertSame('2026-12-24 03:00:00', $rental->from_at->format('Y-m-d H:i:s'), '9 in Dhaka');

        // Somebody else at the same time: back to the same page with the words.
        $this->post(route('panel.rentals.store'), ['name' => 'সালাম', 'mobile' => '01711000010', 'key' => (string) Str::uuid()] + $form)->assertRedirect(route('panel.rentals.create', $times + ['asset' => $this->car->getKey()]))->assertSessionHasErrors('asset_id');

        $this->post(route('panel.rentals.receive', $rental), $this->form('receive', ['amount' => '১,০০০']))->assertSessionHasNoErrors();
        $this->post(route('panel.rentals.deposit', $rental), $this->form('deposit', ['amount' => '৩০০০']))->assertSessionHasNoErrors();
        $this->assertBooks([400000, -100000, -300000, 0, 0]);
        $this->wentAndCame($rental);
        $this->post(route('panel.rentals.charges', $rental), ['rows' => [['kind' => 'toll', 'label' => 'সেতু', 'amount' => '২৫০.৫০'], ['kind' => 'other', 'label' => '', 'amount' => ''], ['kind' => 'discount', 'label' => '', 'amount' => '৫০.৫০']]])->assertSessionHasNoErrors();
        $this->post(route('panel.rentals.bill', $rental), $this->form('bill', []))->assertSessionHasNoErrors();
        $this->assertMoney(['bill' => 470000, 'owed' => 370000], $rental);
        $this->post(route('panel.rentals.deposit_back', $rental), $this->form('back', ['taken' => '২০০০', 'cash' => '১০০০']))->assertSessionHasNoErrors();
        $this->post(route('panel.rentals.receive', $rental), $this->form('receive', ['amount' => '১৭০০.০১']))->assertRedirect(route('panel.rentals.show', $rental).'#receive')->assertSessionHasErrors('receive_amount');
        $this->post(route('panel.rentals.receive', $rental), $this->form('receive', ['amount' => '১৭০০']))->assertSessionHasNoErrors();
        $this->assertSame('completed', $this->stateOf($rental));
        $this->assertBooks([470000, 0, 0, -475050, 5050]);
        $this->get(route('panel.rentals.show', $rental))->assertOk()->assertSee(__('rentals.all_settled'));
    }

    public function test_every_page_in_both_languages(): void
    {
        $this->business->forceFill(['name' => 'Rent House'])->save();
        $this->car = Vehicles::save($this->business, $this->car, ['name' => 'Dhaka Metro Ga 11-2222', 'ownership' => 'own', 'vehicle_kind' => 'car', 'reg_no' => 'Dhaka Metro Ga 11-2222']);
        $rental = $this->booking(['name' => 'Karim', 'advance_asked_paisa' => 100000, 'deposit_asked_paisa' => 200000, 'km_included' => 100, 'extra_km_paisa' => 2000, 'extra_hour_paisa' => 30000, 'pickup' => 'Mirpur', 'destination' => 'Savar', 'note' => 'call first']);
        $this->receive($rental, 500);
        $this->takeDeposit($rental, 2000);
        $this->pages([route('panel.rentals.index'), route('panel.rentals.calendar'), route('panel.rentals.calendar', ['view' => 'day', 'from' => '2026-12-24']), route('panel.rentals.create'), route('panel.rentals.create', ['from_at' => '2026-12-28T09:00', 'to_at' => '2026-12-29T09:00']), route('panel.rentals.create', ['from_at' => '2026-12-28T09:00', 'to_at' => '2026-12-29T09:00', 'asset' => $this->car->getKey()]),
            route('panel.rentals.show', $rental), route('panel.rentals.edit', $rental), route('panel.rentals.settings'), route('panel.rentals.rates'), route('panel.rentals.rates.edit', 'usual'), route('panel.rentals.rates.edit', $this->car->getKey())]);
        $this->clock('2026-12-24 09:00');
        Rentals::out($rental, $this->at('2026-12-24 09:00'), null);
        $this->clock('2026-12-25 12:00');
        $this->pages([route('panel.rentals.show', $rental), route('panel.rentals.index'), route('panel.rentals.calendar')]);
        $this->clock('2026-12-24 09:00');
        $this->wentAndBack($rental);
        Charges::put($rental, 'hand', [['kind' => 'damage', 'label' => 'mirror', 'amount_paisa' => 70000], ['kind' => 'discount', 'amount_paisa' => 1000]], null);
        $this->pages([route('panel.rentals.show', $rental), route('panel.rentals.index')]);
        $this->bill($rental);
        $this->pages([route('panel.rentals.show', $rental), route('panel.rentals.index', ['state' => 'returned']), route('panel.rentals.index', ['q' => 'karim'])]);
    }

    public function test_the_bill_on_paper(): void
    {
        $rental = $this->booking();
        $this->receive($rental, 2000);
        $this->takeDeposit($rental, 1000);
        $this->get(route('panel.rentals.bill.print', $rental))->assertOk()->assertSee(__('rentals.bill.draft'))->assertSee('paper-a4', false);
        $this->wentAndCame($rental);
        Charges::put($rental, 'hand', [['kind' => 'discount', 'amount_paisa' => 50000]], null);
        $bill = $this->bill($rental);
        $paper = $this->get(route('panel.rentals.bill.print', [$rental, 'paper' => 'thermal80']))->assertOk()->assertSee('paper-thermal80', false)->assertSee(__('rentals.bill.title'));
        $text = strip_tags((string) $paper->getContent());
        foreach ([Display::digits($bill->number), 'করিম সাহেব', '২৪/১২/২০২৬ ০৯:০০', '২৫/১২/২০২৬ ০৯:০০', '৪,৫০০', '২,৫০০', '১,০০০'] as $words) {
            $this->assertStringContainsString($words, $text);
        }
        $this->assertStringNotContainsString('01711000009', $text);
        $this->assertStringNotContainsString(__('rentals.bill.no_vat'), $text);
        $this->business->forceFill(['settings' => ['vat' => ['enabled' => true, 'registration' => 'registered']] + (array) $this->business->settings])->save();
        $this->get(route('panel.rentals.bill.print', $rental))->assertOk()->assertSee(__('rentals.bill.no_vat'));
    }

    public function test_costs_and_what_is_left(): void
    {
        $rental = $this->booking();
        $this->wentAndCame($rental);
        $this->bill($rental);
        $this->receive($rental, 5000);
        $this->assertSame('completed', $this->stateOf($rental));
        $heading = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('account_type', 'expense')->where('is_category', true)->where('status', 'active')->orderBy('code')->value('id');
        $form = $this->form('cost', ['heading' => $heading, 'amount' => '৮০০.২৫', 'note' => 'তেল']);

        // Also after the rental is over, and once for a form sent twice.
        $this->post(route('panel.rentals.cost', $rental), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.rentals.cost', $rental), $form)->assertSessionHasNoErrors();
        $this->assertSame(['income' => 500000, 'cost' => 80025, 'left' => 419975], Profit::of($rental));
        $voucher = Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'expense')->sole();
        $this->assertSame([(string) $rental->getKey(), (string) $this->car->getKey()], [(string) $voucher->operation_id, (string) $voucher->asset_id]);
        $this->assertSame('completed', $this->stateOf($rental), 'a cost changes nothing for the customer');
        $this->get(route('panel.rentals.show', $rental))->assertOk()->assertSee('৪,১৯৯.৭৫');
    }

    public function test_calling_off_and_prolonging_from_the_page(): void
    {
        $rental = $this->booking();
        $this->receive($rental, 2000);
        $this->post(route('panel.rentals.cancel', $rental), $this->form('cancel', ['reason' => 'ছোট', 'now' => '1']))->assertSessionHasErrors('cancel_reason');
        $this->post(route('panel.rentals.cancel', $rental), $this->form('cancel', ['reason' => 'ক্রেতা আর যাবেন না', 'keep' => '৩০০০', 'now' => '1']))->assertSessionHasErrors('cancel_keep');
        $this->post(route('panel.rentals.cancel', $rental), $this->form('cancel', ['reason' => 'ক্রেতা আর যাবেন না', 'keep' => '৫০০']))->assertSessionHasNoErrors();
        $this->get(route('panel.rentals.index'))->assertOk()->assertSee(__('rentals.today.open'))->assertSee(__('rentals.to_give_back', ['amount' => '৳১,৫০০.০০']));
        $this->post(route('panel.rentals.refund', $rental), $this->form('refund', ['amount' => '1500']))->assertSessionHasNoErrors();
        $this->get(route('panel.rentals.index'))->assertOk()->assertDontSee(__('rentals.today.open'));
        $this->assertBooks([50000, 0, 0, -50000, 0]);

        $next = $this->booking();
        $this->clock('2026-12-24 09:00');
        Rentals::out($next, $this->at('2026-12-24 09:00'), null);
        $this->post(route('panel.rentals.prolong', $next), ['prolong_to_at' => '2026-12-24T10:00'])->assertSessionHasErrors('prolong_to_at');
        $this->post(route('panel.rentals.prolong', $next), ['prolong_to_at' => '২০২৬-১২-২৬T০৯:০০', 'prolong_rent' => '৯০০০'])->assertSessionHasNoErrors();
        $this->assertSame(900000, $next->fresh()->rent_paisa);
    }

    public function test_who_may_do_what(): void
    {
        $rental = $this->booking();
        $this->receive($rental, 2000);
        $this->takeDeposit($rental, 1000);
        $voucher = RentalBooks::live($rental)->firstOrFail();

        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.rentals.create'))->assertForbidden();
        $this->post(route('panel.rentals.receive', $rental), $this->form('receive', ['amount' => '1']))->assertForbidden();
        $this->get(route('panel.rentals.settings'))->assertForbidden();

        // Data entry books and takes money, but gives none back, reverses nothing and sets no rates.
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.rentals.show', $rental))->assertOk()->assertDontSee('name="cancel_now"', false)->assertDontSee('/vouchers/'.$voucher->getKey().'/reverse', false);
        $this->post(route('panel.rentals.receive', $rental), $this->form('receive', ['amount' => '100']))->assertSessionHasNoErrors();
        $this->post(route('panel.rentals.reverse', [$rental, $voucher]), ['reason' => 'ভুল লেখা হয়েছিল তাই'])->assertForbidden();
        $this->post(route('panel.rentals.deposit_back', $rental), $this->form('back', ['cash' => '1000']))->assertForbidden();
        $this->post(route('panel.rentals.cancel', $rental), $this->form('cancel', ['reason' => 'ক্রেতা আর যাবেন না', 'now' => '1']))->assertForbidden();
        $this->put(route('panel.rentals.rates.save', 'usual'), ['day' => '1'])->assertForbidden();
        // Five in a hundred is the most this role lets off (M12.05).
        $this->post(route('panel.rentals.charges', $rental), ['rows' => [['kind' => 'discount', 'amount' => '250.01']]])->assertSessionHasErrors('charges');
        $this->post(route('panel.rentals.charges', $rental), ['rows' => [['kind' => 'discount', 'amount' => '250']]])->assertSessionHasNoErrors();
        $this->post(route('panel.rentals.cancel', $rental), $this->form('cancel', ['reason' => 'ক্রেতা আর যাবেন না']))->assertSessionHasNoErrors();
        $this->assertBooks([310000, -210000, -100000, 0, 0]);

        // Off for the business: nobody opens it.
        DB::table('business_modules')->where('business_id', $this->business->getKey())->where('module', 'M39')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.rentals.index'))->getStatusCode());
    }

    public function test_reversing_on_the_page_only_what_is_of_this_rental(): void
    {
        $one = $this->booking();
        $two = $this->booking(['from_at' => $this->at('2026-12-28 09:00'), 'to_at' => $this->at('2026-12-29 09:00')]);
        $voucher = $this->receive($one, 2000);
        $why = ['reason' => 'ভুল লেখা হয়েছিল তাই'];
        $this->post(route('panel.rentals.reverse', [$two, $voucher]), $why)->assertNotFound();
        $this->post(route('panel.rentals.reverse', [$one, $voucher]), ['reason' => 'না'])->assertSessionHasErrors('reason');
        $this->post(route('panel.rentals.reverse', [$one, $voucher]), $why)->assertSessionHasNoErrors();
        $this->assertBooks([0, 0, 0, 0, 0]);
        $this->post(route('panel.rentals.reverse', [$one, $voucher]), $why)->assertSessionHasErrors('reason');
    }

    public function test_the_rules_and_the_copy_of_the_data(): void
    {
        $this->put(route('panel.rentals.settings.save'), ['gap_minutes' => '৩০', 'half_hours' => '৮', 'advance_percent' => '২০', 'fuel_by' => 'owner', 'paper' => 'thermal80', 'bill_note' => 'ধন্যবাদ'])->assertSessionHasNoErrors();
        $this->assertSame(['gap_minutes' => 30, 'half_hours' => 8, 'advance_percent' => 20, 'fuel_by' => 'owner', 'paper' => 'thermal80', 'bill_note' => 'ধন্যবাদ', 'notice' => 0], RentalSettings::of($this->business->fresh()));
        $this->put(route('panel.rentals.settings.save'), ['gap_minutes' => '1441', 'half_hours' => '0', 'advance_percent' => '101', 'fuel_by' => 'x', 'paper' => 'a5'])->assertSessionHasErrors(['gap_minutes', 'half_hours', 'advance_percent', 'fuel_by', 'paper']);

        $rental = $this->booking();
        $sets = collect(ExportSets::business($this->business->fresh())['sets'])->keyBy('key');
        $this->assertSame([(string) $rental->getKey()], $sets['rentals']['query']->pluck('operation_id')->all());
        $this->assertSame(['form_key'], $sets['rentals']['drop']);
        $this->assertTrue($sets->has('rental_charges') && $sets->has('rental_rates'));
    }

    private function wentAndBack(Rental $rental): void
    {
        $this->clock('2026-12-25 10:00');
        Rentals::back($rental, $this->at('2026-12-25 09:00'), null);
    }

    /** No missing words, no Blade left over; the English page has no Bangla in it. @param list<string> $urls */
    private function pages(array $urls): void
    {
        foreach (['bn', 'en'] as $lang) {
            foreach ($urls as $url) {
                $html = (string) $this->withSession(['locale' => $lang])->get($url)->assertOk()->getContent();
                $html = (string) preg_replace(['/<script.*?<\/script>/s', '/(href|action|formaction|src)="[^"]*"/'], '', $html);
                $this->assertDoesNotMatchRegularExpression('/(rentals|vehicles|ui|vouchers|income_expense|rental_handovers)\.[a-z_]+/', $html, $lang.' '.$url);
                $this->assertDoesNotMatchRegularExpression('/@(if|elseif|else|endif|include|foreach|endforeach|class|error|php|csrf|checked|selected)\b/', $html, $lang.' '.$url);

                if ($lang === 'en' && preg_match('/<main.*?<\/main>/s', $html, $main) === 1) {
                    $left = str_replace(['৳', '০-৯', '০১৭১২৩৪৫৬৭৮'], '', $main[0]);
                    $this->assertSame([], preg_match_all('/.{0,40}[\x{0980}-\x{09FF}]+.{0,40}/u', $left, $found) > 0 ? $found[0] : [], $url);
                }
            }
        }
    }
}
