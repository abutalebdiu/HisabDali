<?php

namespace App\Modules\StaffFunds\Tests;

use App\Models\AuditLog;
use App\Modules\Notifications\Models\Notification;
use App\Models\Voucher;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\StaffFunds\Models\StaffTaxCard;
use App\Modules\StaffFunds\Models\StaffTaxDeposit;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\Gratuity;
use App\Modules\StaffFunds\Support\ServiceTime;
use App\Modules\StaffFunds\Support\TaxDeposits;
use App\Modules\StaffFunds\Support\TaxNews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M79.10 Tax cards, deposits, the certificate and the notice; gratuity. Added by hand (batch 26). */
class TaxAndGratuityTest extends TestCase
{
    use RefreshDatabase, StaffFundsTestSetup;

    public function test_the_card_keeps_its_secrets(): void
    {
        [, $business, $karim] = $this->wellPaid();
        $this->switchOn($business, 'tax');
        $url = route('panel.staff_funds.tax.save', $karim);
        $this->get(route('panel.staff_funds.tax.show', $karim))->assertOk()->assertSee('কার্ড নেই');
        $this->put($url, ['category' => 'queen', 'year' => '2026-27'])->assertSessionHasErrors('category');
        $this->put($url, ['category' => 'disability', 'dependants' => '১', 'tin' => '১২৩৪-৫৬৭৮-৯০১২', 'investment' => '৫০,০০০', 'is_on' => 1, 'year' => '2026-27'])->assertSessionHasNoErrors();
        $card = StaffTaxCard::query()->sole();
        $this->assertSame(['disability', '1', '123456789012', '9012', 5000000, true], [$card->category, $card->dependants, $card->tin, $card->tin_last4, $card->investment_paisa, $card->is_on]);
        $raw = json_encode(DB::table('staff_tax_cards')->first());
        $this->assertStringNotContainsString('disability', $raw);
        $this->assertStringNotContainsString('123456789012', $raw);
        $this->assertArrayNotHasKey('category_enc', $card->toArray());
        $this->get(route('panel.staff_funds.tax.show', $karim))->assertOk()->assertSee('••••৯০১২')->assertDontSee('123456789012')->assertDontSee('১২৩৪৫৬৭৮৯০১২');

        // An empty TIN leaves it; the box takes it away.
        $this->put($url, ['category' => 'general', 'is_on' => 1, 'year' => '2026-27'])->assertSessionHasNoErrors();
        $this->assertSame('9012', $card->fresh()->tin_last4);
        $this->put($url, ['category' => 'general', 'no_tin' => 1, 'year' => '2026-27'])->assertSessionHasNoErrors();
        $this->assertSame([null, false], [$card->fresh()->tin, $card->fresh()->is_on]);

        foreach (AuditLog::query()->withoutGlobalScopes()->where('event', 'hr.fund.tax_card')->get() as $log) {
            $this->assertDoesNotMatchRegularExpression('/disability|9012|50000/', json_encode([$log->summary, $log->changes, $log->meta]));
        }

        // Somebody who sees salaries but not the funds sees no group.
        $this->card($karim, ['category' => 'disability', 'dependants' => '1']);
        $run = PayRuns::draft($business, self::MONTH, (string) $business->owner_id);
        $this->helperWith($business, ['hr.salary.view']);
        $this->get(route('panel.payroll.line', [$run, $run->lines()->sole()]))->assertOk()->assertDontSee('প্রতিবন্ধী')->assertDontSee('করের হিসাব ধাপে ধাপে');
    }

    public function test_deposits_the_notice_and_the_certificate(): void
    {
        [$owner, $business, $karim] = $this->wellPaid();
        $this->switchOn($business, 'tax');
        $this->card($karim, ['tin' => '123456789012']);
        $run = $this->approved($business);
        $tax = 166667;
        // Two weeks after the month; of June: kept by the 20th seven days later, after it the next day.
        $this->assertSame(['2026-12-14', '2027-06-27', '2027-06-22', '2027-07-01'], [TaxDeposits::lastDay('2026-11'), TaxDeposits::lastDay('2027-06', '2027-06-20'), TaxDeposits::lastDay('2027-06', '2027-06-21'), TaxDeposits::lastDay('2027-06', '2027-06-30')]);

        // Nine days before: silence. Three days before: once. After it: once more.
        $told = fn () => Notification::query()->withoutGlobalScopes()->where('type', 'staff_fund.tax_due')->where('channel', Notification::IN_APP)->count();
        $this->assertSame(0, TaxNews::run());
        $this->clockAt('2026-12-11 10:10');
        TaxNews::run();
        TaxNews::run();
        $this->assertSame(1, $told());
        $this->clockAt('2026-12-15 10:10');
        TaxNews::run();
        TaxNews::run();
        $this->assertSame(2, $told());
        $this->assertDoesNotMatchRegularExpression('/১,৬৬৬|1,666|করিম/u', json_encode(Notification::query()->withoutGlobalScopes()->where('type', 'staff_fund.tax_due')->get(), JSON_UNESCAPED_UNICODE));

        $this->get(route('panel.staff_funds.deposits.index'))->assertOk()->assertSee('৳১,৬৬৬.৬৭')->assertSee('দিন পার হয়েছে');
        $form = ['month' => '2026-11', 'amount' => '১০০০', 'account_id' => $this->cash($business), 'day' => '২০২৬-১২-১৫', 'challan_no' => 'T-২৬/১২৩', 'challan_on' => '2026-12-15', 'key' => $this->key()];
        $url = route('panel.staff_funds.deposits.store');
        $this->post($url, ['challan_no' => ''] + $form)->assertSessionHasErrors('challan_no');
        $this->post($url, ['amount' => '1667'] + $form)->assertSessionHasErrors('amount');
        $this->post($url, $form)->assertSessionHasNoErrors();
        $this->post($url, $form)->assertSessionHasNoErrors();
        $this->assertSame([1, $tax - 100000, -($tax - 100000)], [StaffTaxDeposit::query()->count(), TaxDeposits::left($business, '2026-11'), $this->book($business, '2170')]);

        // The sheet cannot go while its tax is deposited, from any page.
        $this->post(route('panel.payroll.reverse', $run), ['reason' => 'হাজিরা ভুল লেখা হয়েছিল'])->assertSessionHasErrors('run');
        $page = $this->get(route('panel.staff_funds.tax.certificate', [$karim, 'year' => '2026-27']))->assertOk()->assertSee('T-26/123')->assertSee('••••৯০১২')->assertDontSee('১২৩৪৫৬৭৮৯০১২')->assertSee('৳১,৬৬৬.৬৭');
        $this->noKeys((string) $page->getContent());
        $this->get(route('panel.staff_funds.tax.certificate', [$karim, 'year' => '2026-27', 'lang' => 'en', 'tin' => 1]))->assertOk()->assertSee('123456789012')->assertSee('2027-28')->assertDontSee('সনদ');
        $this->get(route('panel.staff_funds.tax.certificate', [$karim, 'year' => '2025-26']))->assertOk()->assertSee('কর কাটা হয়নি');

        $voucher = Voucher::query()->where('voucher_type', 'staff_tax_deposit')->sole();
        $this->assertStringNotContainsString('1,000', (string) AuditLog::query()->withoutGlobalScopes()->where('event', 'hr.fund.staff_tax_deposit.created')->sole()->summary);
        $this->post(route('panel.staff_funds.undo', $voucher), ['reason' => 'ভুল চালান লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame([$tax, -$tax], [TaxDeposits::left($business, '2026-11'), $this->book($business, '2170')]);
        $this->post(route('panel.payroll.reverse', $run), ['reason' => 'হাজিরা ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame([], TaxDeposits::months($business));

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            foreach ([route('panel.staff_funds.tax.index'), route('panel.staff_funds.tax.index', ['year' => '2025-26']), route('panel.staff_funds.tax.show', $karim), route('panel.staff_funds.deposits.index'), route('panel.staff_funds.gratuity.index')] as $one) {
                $this->noKeys((string) $this->get($one)->assertOk()->getContent());
            }
        }
    }

    public function test_service_is_counted_to_the_day(): void
    {
        [, $business] = $this->owner();
        $one = $this->employee($business, 'ক', ['joined_on' => '2016-01-01']);
        $this->assertSame(['years' => 0, 'months' => 0, 'days' => 0], ServiceTime::of($one, '2015-12-31'));
        $this->assertSame(['years' => 1, 'months' => 0, 'days' => 0], ServiceTime::of($one, '2016-12-31'));
        // Six months are not over six months; a day more is.
        $this->assertSame([1, 1, 2], [ServiceTime::years($one, '2017-06-30'), ServiceTime::years($one, '2017-06-30', true), ServiceTime::years($one, '2017-07-01', true)]);
        $one->away = [['2017-01-01', '2017-12-31']];
        $this->assertSame(1, ServiceTime::years($one, '2017-12-31'));
    }

    public function test_gratuity_by_the_rule_and_set_aside(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [$owner, $business] = $this->owner();
        $old = $this->employee($business, 'আবদুল', ['joined_on' => '2016-01-01']);
        $new = $this->employee($business, 'নতুন', ['joined_on' => '2026-06-01']);
        $day = $this->employee($business, 'দিনমজুর', ['joined_on' => '2024-01-01', 'pay_kind' => 'daily']);
        $this->pay($old, ['basic_paisa' => 2000000, 'allowances' => [['key' => 'house', 'name' => null, 'way' => 'percent', 'value' => 5000]]], '2016-01-01');
        $this->pay($new);
        $this->pay($day, ['kind' => 'daily', 'basic_paisa' => 60000], '2024-01-01');
        $this->assertSame([false, 0], [Gratuity::due($old, '2026-12-05')['on'], Gratuity::due($old, '2026-12-05')['paisa']]);
        $this->post(route('panel.staff_funds.gratuity.store'), ['day' => '2026-12-05'])->assertSessionHasErrors('day');
        $this->switchOn($business, 'gratuity');

        // Ten years and eleven months: eleven years of 45 days. House rent does not count until it is ticked.
        $this->assertSame(['on' => true, 'years' => 11, 'days' => 45, 'wage_paisa' => 2000000, 'paisa' => 33000000, 'set_aside' => 0], Gratuity::due($old, '2026-12-05'));
        // Exactly ten years is not over ten years.
        $this->assertSame([10, 30], [Gratuity::due($old, '2025-12-31')['years'], Gratuity::due($old, '2025-12-31')['days']]);
        // Six months and four days are over six months; below the least years of the business there is nothing.
        $this->assertSame([1, 1500000], [Gratuity::due($new, '2026-12-05')['years'], Gratuity::due($new, '2026-12-05')['paisa']]);
        $this->assertSame([3, 1800000, 5400000], array_values(array_intersect_key(Gratuity::due($day, '2026-12-05'), ['years' => 1, 'wage_paisa' => 1, 'paisa' => 1])));
        $this->switchOn($business, 'gratuity', ['gratuity_from_years' => 5, 'gratuity_allowances' => ['house']]);
        $this->assertSame([0, 49500000], [Gratuity::due($new, '2026-12-05')['paisa'], Gratuity::due($old, '2026-12-05')['paisa']]);
        $this->switchOn($business, 'gratuity', ['gratuity_from_years' => 5, 'gratuity_allowances' => []]);

        // Set aside: what is due for one, then only what is missing.
        $url = route('panel.staff_funds.gratuity.store');
        $this->get(route('panel.staff_funds.gratuity.index'))->assertOk()->assertSee('৳৩,৩০,০০০.০০');
        $this->post($url, ['day' => '2025-12-31'])->assertSessionHasNoErrors();
        $this->assertSame([-20000000, 20000000], [$this->book($business, '2180', $old), $this->book($business, '5987')]);
        $this->post($url, ['day' => '2026-12-05', 'some' => [(string) $old->id]])->assertSessionHasNoErrors();
        $this->assertSame([33000000, 0], [Gratuity::due($old, '2026-12-05')['set_aside'], (int) Gratuity::everybody($business, '2026-12-05')->sum('missing')]);
        $this->post($url, ['day' => '2026-12-05'])->assertSessionHasErrors('day');
        $this->assertSame(13000000, (int) Voucher::query()->where('voucher_type', 'gratuity_set')->where('voucher_date', '2026-12-05')->sole()->total_paisa);
        $this->get(route('panel.staff_funds.gratuity.index', ['print' => 1]))->assertOk()->assertSee('আবদুল');
        $first = Voucher::query()->where('voucher_type', 'gratuity_set')->where('voucher_date', '2025-12-31')->sole();
        $this->post(route('panel.staff_funds.undo', $first), ['reason' => 'ভুল দিনে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame([-13000000, 13000000], [$this->book($business, '2180', $old), $this->book($business, '5987')]);
        $this->assertSame(1, (int) FundSettings::of($business->fresh())['gratuity_on']);
    }
}
