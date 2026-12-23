<?php

namespace App\Modules\StaffFunds\Tests;

use App\Models\Voucher;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\StaffFunds\Models\StaffPfMember;
use App\Modules\StaffFunds\Models\StaffPfRow;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\PfBook;
use App\Modules\StaffFunds\Support\ProvidentFund;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M79.10 The register of the provident fund: members, opening, interest, the fund's own bank, leaving; always equal to 2175. Added by hand (batch 26). */
class ProvidentFundTest extends TestCase
{
    use RefreshDatabase, StaffFundsTestSetup;

    public function test_it_is_on_only_with_who_confirmed_the_rules(): void
    {
        [, $business] = $this->owner();
        $url = route('panel.staff_funds.settings.save', 'pf');
        $form = ['on' => 1, 'pf_own' => '৭.৫', 'pf_business' => '৭', 'pf_min_months' => '১২'];
        $this->get(route('panel.staff_funds.settings', ['part' => 'pf']))->assertOk()->assertSee('যাচাই করা হয়নি')->assertSee('s. 264');
        $this->put($url, $form)->assertSessionHasErrors(['by', 'day']);
        $this->assertFalse(FundSettings::isOn($business->fresh(), 'pf'));
        $this->put($url, $form + ['by' => 'রফিক আহমেদ', 'day' => '২০২৬-০১-০২', 'vest_years' => ['1', '3', ''], 'vest_percent' => ['50', '25', '']])->assertSessionHasErrors('vest_years');
        $this->put($url, $form + ['by' => 'রফিক আহমেদ', 'day' => '২০২৬-০১-০২', 'vest_years' => ['১', '৩', ''], 'vest_percent' => ['২৫', '১০০', '']])->assertSessionHasNoErrors();
        $set = FundSettings::of($business->fresh());
        $this->assertSame([1, 750, 700, 12, [[1, 25], [3, 100]]], [$set['pf_on'], $set['pf_own_bp'], $set['pf_business_bp'], $set['pf_min_months'], $set['pf_vesting']]);
        $this->assertSame([0, 0], [$set['tax_on'], $set['gratuity_on']]);

        // Another rate is allowed, with a word about the law.
        $this->put($url, ['pf_own' => '10', 'by' => 'রফিক আহমেদ', 'day' => '2026-01-02'] + $form)->assertSessionHasNoErrors();
        $this->get(route('panel.staff_funds.settings', ['part' => 'pf']))->assertOk()->assertSee('৭ থেকে ৮%-এর বাইরে');
        // A form that comes back does not put the tick back.
        $this->from(route('panel.staff_funds.settings', ['part' => 'pf']))->followingRedirects()->put($url, ['_ticks' => ['on'], 'pf_own' => 'x', 'by' => 'রফিক আহমেদ', 'day' => '2026-01-02'] + array_diff_key($form, ['on' => 1]))->assertOk()->assertDontSee('value="1" checked', false);
    }

    public function test_opening_interest_and_the_bank_of_the_fund(): void
    {
        [$owner, $business, $karim] = $this->wellPaid();
        $this->switchOn($business, 'pf', ['pf_vesting' => [[1, 50], [5, 100]]]);
        $salma = $this->employee($business, 'সালমা খাতুন');
        $this->pay($salma);
        $me = (string) $owner->id;

        // Members by their own choice, from a day on.
        $this->post(route('panel.staff_funds.pf.join_many'), ['people' => [(string) $karim->id, (string) $salma->id], 'from_on' => '২০২৬-০১-০১'])->assertSessionHasNoErrors();
        $this->assertSame(2, StaffPfMember::query()->count());
        $this->post(route('panel.staff_funds.pf.join', $karim), ['from_on' => '2026-02-01'])->assertSessionHasErrors('from_on');

        // 300 and 200 held by the business from before, 500 in the bank of the fund.
        $form = ['own' => '৩০০', 'business' => '২০০', 'place' => 'books', 'day' => '2026-11-01', 'key' => $this->key()];
        $this->post(route('panel.staff_funds.pf.opening', $karim), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.staff_funds.pf.opening', $karim), $form)->assertSessionHasNoErrors();
        $this->assertFund($business, $karim, 30000, 20000);
        $this->assertSame([50000, 1], [$this->book($business, '3030'), Voucher::query()->where('voucher_type', 'staff_fund_in')->count()]);
        $this->post(route('panel.staff_funds.pf.opening', $salma), ['own' => '500', 'place' => 'fund', 'day' => '2026-11-01', 'key' => $this->key()])->assertSessionHasNoErrors();
        $this->assertFund($business, $salma, 0, 0);
        $this->assertSame(['own' => 50000, 'business' => 0], ProvidentFund::inFund($salma));

        // November: 7% of 60,000 and as much again. Salma is not here for a year yet.
        $run = $this->approved($business);
        $this->assertFund($business, $karim, 450000, 440000);

        // Interest the business gives: a cost, shared by what each has there.
        $this->post(route('panel.staff_funds.pf.interest'), ['amount' => '১০০', 'place' => 'books', 'day' => '2026-12-01', 'key' => $this->key()])->assertSessionHasNoErrors();
        $this->assertSame([420000 + 10000, 10000], [$this->book($business, '5986'), array_sum(PfBook::balance($karim, 'books')) - 890000]);
        // Profit of the fund's own bank: no entry in the books.
        $n = Voucher::query()->count();
        $this->post(route('panel.staff_funds.pf.interest'), ['amount' => '7', 'place' => 'fund', 'day' => '2026-12-01', 'key' => $this->key()])->assertSessionHasNoErrors();
        $this->assertSame([$n, 50700], [Voucher::query()->count(), ProvidentFund::inFund($salma)['own']]);

        // What the business holds goes to the bank of the fund.
        $before = $this->book($business, '1010');
        $this->post(route('panel.staff_funds.pf.move'), ['account_id' => $this->cash($business), 'day' => '2026-12-02', 'key' => $this->key()])->assertSessionHasNoErrors();
        $this->assertFund($business, $karim, 0, 0);
        $this->assertSame([-900000, 900000], [$this->book($business, '1010') - $before, array_sum(ProvidentFund::inFund($karim))]);
        $this->post(route('panel.staff_funds.pf.move'), ['account_id' => $this->cash($business), 'day' => '2026-12-02', 'key' => $this->key()])->assertSessionHasErrors('day');

        // So neither the salary nor the interest can be taken back now.
        $this->post(route('panel.payroll.reverse', $run), ['reason' => 'হাজিরা ভুল লেখা হয়েছিল'])->assertSessionHasErrors('run');
        $this->assertSame(PayRun::APPROVED, $run->fresh()->state);
        $interest = Voucher::query()->where('voucher_type', 'staff_fund_in')->orderByDesc('created_at')->first();
        $this->post(route('panel.staff_funds.undo', $interest), ['reason' => 'ভুল অঙ্ক লেখা হয়েছিল'])->assertSessionHasErrors('fund');
        $this->assertTrue($interest->fresh()->isPosted());

        // The fund pays a part; then the money that went there cannot come back by reversing.
        $this->post(route('panel.staff_funds.pf.paid', $karim), ['own' => '999999', 'day' => '2026-12-03', 'key' => $this->key()])->assertSessionHasErrors('own');
        $this->post(route('panel.staff_funds.pf.paid', $karim), ['own' => '1000', 'business' => '0', 'day' => '2026-12-03', 'key' => $this->key()])->assertSessionHasNoErrors();
        $out = Voucher::query()->where('voucher_type', 'staff_fund_out')->sole();

        try {
            Vouchers::reverse($out, 'ভুল হিসাবে লেখা হয়েছিল', $me);
            $this->fail('The money was paid out already.');
        } catch (VoucherException $e) {
            $this->assertSame('fund_moved', $e->codeKey);
        }

        $paid = StaffPfRow::query()->where('kind', 'paid')->sole();
        $this->post(route('panel.staff_funds.pf.undo_rows', $paid->batch), ['reason' => 'ভুল লোকের নামে লেখা'])->assertSessionHasNoErrors();
        $this->post(route('panel.staff_funds.undo', $out), ['reason' => 'ভুল হিসাবে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame($before, $this->book($business, '1010'));
        $this->assertSame(900000, array_sum(ProvidentFund::balance($karim)));
        $this->assertSame(900000, -$this->book($business, '2175', $karim));

        // Leaving after not quite two years: all of the own part, half of the business's.
        $have = ProvidentFund::balance($karim);
        $gets = ProvidentFund::leave($karim, '2026-12-05');
        $this->assertSame([$have['own'], intdiv($have['business'], 2)], [$gets['own'], $gets['business']]);
        $this->assertStringContainsString('৫০%', $gets['why']);

        // What the final settlement does: the entry, and the register told.
        $entry = Posting::post($business, '2026-12-05', [['account' => '2175', 'debit' => array_sum($have), 'party_id' => (string) $karim->party_id], ['account' => '5986', 'credit' => $have['business'] - $gets['business']], ['account' => '2020', 'credit' => $gets['own'] + $gets['business'], 'party_id' => (string) $karim->party_id]], $run, event: 'test');
        ProvidentFund::settled($karim, '2026-12-05', $run, $me);
        $this->assertFund($business, $karim, 0, 0);
        Posting::reverse($entry, 'পরীক্ষার জন্য ফেরত', userId: $me);
        ProvidentFund::unsettled($run);
        $this->assertFund($business, $karim, $have['own'], $have['business']);

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            foreach ([route('panel.staff_funds.index'), route('panel.staff_funds.pf.index'), route('panel.staff_funds.pf.show', $karim), route('panel.staff_funds.pf.show', [$karim, 'print' => 1]), route('panel.staff_funds.settings', ['part' => 'pf']), route('panel.staff_funds.settings', ['part' => 'gratuity']), route('panel.staff_funds.settings')] as $url) {
                $page = $this->get($url)->assertOk();
                $this->noKeys((string) $page->getContent());
                $locale === 'en' && $this->assertDoesNotMatchRegularExpression('/তহবিল|গ্র্যাচুইটি|বেতন/u', strip_tags((string) preg_replace('/<(script|style|nav|aside|header)\b.*?<\/\1>/s', '', (string) $page->getContent())), $url);
            }
        }

        // The general page of a voucher shows it to whoever may see the funds, and to nobody else.
        $this->get(route('panel.vouchers.show', $out))->assertOk();
        $this->helperWith($business, ['core.ledger.account.view', 'core.ledger.ledger.view', 'core.ledger.voucher.reverse']);
        $this->get(route('panel.vouchers.show', $out))->assertStatus(403);
    }

    public function test_stopping_keeps_what_is_there(): void
    {
        [, $business, $karim] = $this->wellPaid();
        $this->switchOn($business, 'pf');
        PfBook::join($karim, '2026-01-01', (string) $business->owner_id);
        $this->post(route('panel.staff_funds.pf.stop', $karim), ['until_on' => '2025-12-31'])->assertSessionHasErrors('until_on');
        $this->post(route('panel.staff_funds.pf.stop', $karim), ['until_on' => '2026-11-29'])->assertSessionHasNoErrors();
        $this->assertSame(0, PayRuns::draft($business, self::MONTH, (string) $business->owner_id)->kept_paisa);
        $this->post(route('panel.staff_funds.pf.join', $karim), ['from_on' => '2026-11-29'])->assertSessionHasErrors('from_on');
        $this->post(route('panel.staff_funds.pf.join', $karim), ['from_on' => '2026-11-30'])->assertSessionHasNoErrors();
        $this->assertSame(420000, PayRuns::work(PayRun::query()->sole())->kept_paisa);
    }

    public function test_who_may_do_what_and_nobody_elses(): void
    {
        [$owner, $business, $karim] = $this->wellPaid();
        $this->switchOn($business, 'pf');
        PfBook::join($karim, '2026-01-01', (string) $owner->id);
        [$salma, $login] = $this->employeeWithLogin($business);
        PfBook::opening($karim, 777700, 0, 'books', '2026-11-01', $this->key(), (string) $owner->id);
        PfBook::opening($salma, 123400, 0, 'books', '2026-11-01', $this->key(), (string) $owner->id);

        // Her own page and nobody else's figures; the office pages are shut.
        $this->asMember($login, $business);
        $this->get(route('panel.my_fund.index'))->assertOk()->assertSee('৳১,২৩৪.০০')->assertDontSee('৳৭,৭৭৭.০০')->assertDontSee('করিম');
        $this->get(route('panel.my_salary.index'))->assertOk()->assertSee(route('panel.my_fund.index'));

        foreach (['panel.staff_funds.index', 'panel.staff_funds.pf.index', 'panel.staff_funds.tax.index', 'panel.staff_funds.deposits.index', 'panel.staff_funds.gratuity.index', 'panel.staff_funds.settings'] as $name) {
            $this->get(route($name))->assertForbidden();
        }

        // Who may only look; and somebody with every right cannot write the own.
        $this->helperWith($business, ['hr.fund.view']);
        $this->get(route('panel.staff_funds.pf.show', $karim))->assertOk()->assertDontSee(route('panel.staff_funds.pf.opening', $karim));
        $this->post(route('panel.staff_funds.pf.opening', $karim), ['own' => '5', 'place' => 'books', 'day' => '2026-11-01', 'key' => $this->key()])->assertForbidden();
        $this->post(route('panel.staff_funds.pf.join', $karim), ['from_on' => '2026-11-01'])->assertForbidden();
        $this->get(route('panel.my_fund.index'))->assertNotFound();
        $helper = $this->helperWith($business, ['hr.fund.view', 'hr.fund.manage', 'hr.fund.pay']);
        $karim->forceFill(['membership_id' => $helper->memberships()->withoutGlobalScopes()->where('business_id', $business->id)->value('id')])->save();
        $this->post(route('panel.staff_funds.pf.opening', $karim), ['own' => '5', 'place' => 'books', 'day' => '2026-11-01', 'key' => $this->key()])->assertSessionHasErrors('own');
        $this->put(route('panel.staff_funds.tax.save', $karim), ['category' => 'hero', 'year' => '2026-27'])->assertSessionHasErrors('category');

        // Another business.
        [, $other] = $this->owner();
        $this->get(route('panel.staff_funds.pf.show', $karim))->assertNotFound();
        $this->get(route('panel.staff_funds.tax.show', $karim))->assertNotFound();
        $this->post(route('panel.staff_funds.undo', Voucher::withoutGlobalScope('business')->where('business_id', $business->id)->firstOrFail()->id), ['reason' => 'ভুল হিসাবে লেখা হয়েছিল'])->assertNotFound();
        $this->assertSame(0, PfBook::register($other)['rows']->count());

        // The module off: nothing opens.
        $this->hrOn($other, false);
        $this->get(route('panel.staff_funds.index'))->assertRedirect();
    }
}
