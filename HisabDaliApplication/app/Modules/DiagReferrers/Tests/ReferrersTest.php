<?php

namespace App\Modules\DiagReferrers\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagReady\Support\Ready;
use App\Modules\DiagReferrers\Models\DiagReferral;
use App\Modules\DiagReferrers\Models\DiagReferralGate;
use App\Modules\DiagReferrers\Models\DiagReferralLine;
use App\Modules\DiagReferrers\Models\DiagReferralPay;
use App\Modules\DiagReferrers\Models\DiagReferrer;
use App\Modules\DiagReferrers\Models\DiagReferrerRate;
use App\Modules\DiagReferrers\Support\ReferralGates;
use App\Modules\DiagReferrers\Support\ReferralRates;
use App\Modules\DiagReferrers\Support\Referrals;
use App\Modules\DiagReferrers\Support\Referrers;
use App\Modules\Home\Tests\Ids;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M77.03 Referring doctors: the list and the chooser, what is seen while the gate is shut, rates, reckoning, giving, taking back, walls. Added by hand (batch 45). */
class ReferrersTest extends TestCase
{
    use CentreSetup;
    use RefreshDatabase;

    /** Words of money that no page may hold while the gate is shut. */
    private const MONEY = ['কমিশন', 'পাওনা', 'হার</', 'commission'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
    }

    /** @param array<string, mixed> $more */
    private function rate(array $more = []): DiagReferrerRate
    {
        return ReferralRates::add($this->centre, $more + ['how' => 'percent', 'percent' => '10', 'starts_on' => '2027-01-01'], $this->by());
    }

    private function reckon(DiagReferrer $doctor, string $until = '2027-01-12'): DiagReferral
    {
        return Referrals::write($this->centre, $doctor, $until, Referrals::preview($this->centre, $doctor, $until)['total'], (string) Str::uuid(), $this->by());
    }

    private function give(DiagReferrer $doctor, int $taka): DiagReferralPay
    {
        return Referrals::give($this->centre, $doctor, $taka * 100, ['account_id' => $this->till(), 'day' => '2027-01-12', 'form_key' => (string) Str::uuid()], $this->by());
    }

    public function test_the_list_of_doctors_and_no_word_of_money_while_it_is_shut(): void
    {
        $this->whole($this->get(route('panel.diag_referrers.index')))->assertSee('এখনো কোনো ডাক্তার যোগ করা হয়নি');
        $this->whole($this->get(route('panel.diag_referrers.create')));
        $this->post(route('panel.diag_referrers.store'), [])->assertSessionHasErrors('party_id');
        // Bangla digits in the mobile.
        $this->post(route('panel.diag_referrers.store'), ['party_name' => 'ডা. নমুনা আহমেদ', 'party_mobile' => '০১৭১১০০০০০১', 'name' => 'ডা. আহমেদ'])->assertSessionHasNoErrors();
        $doctor = DiagReferrer::query()->sole();
        $party = Party::query()->findOrFail($doctor->party_id);
        $this->assertSame(['ডা. আহমেদ', 'active', '+8801711000001'], [$doctor->name, $doctor->state, $party->mobile]);
        $this->post(route('panel.diag_referrers.store'), ['party_id' => $party->id])->assertSessionHasErrors('party_id');

        [$one, $two] = [$this->test('নমুনা রক্ত', 500), $this->test('নমুনা এক্স-রে', 700, 'xray')];
        $this->bill([$one, $two], ['referrer_id' => (string) $doctor->id]);
        $this->bill([$one], ['referrer_id' => (string) $doctor->id, 'day' => '2026-12-30']);
        $this->bill([$one]);

        foreach (['bn', 'en'] as $locale) {
            foreach (['index' => [], 'show' => [$doctor], 'edit' => [$doctor], 'create' => []] as $page => $with) {
                $html = (string) $this->whole($this->withSession(['locale' => $locale])->get(route('panel.diag_referrers.'.$page, $with)))->getContent();
                $this->assertStringNotContainsString('1711000001', $html);

                // The menu has words of its own.
                $main = (string) preg_replace('#^.*<main\b#s', '', $html);

                foreach (self::MONEY as $word) {
                    $this->assertStringNotContainsStringIgnoringCase($word, $main, $page);
                }
            }
        }

        $this->withSession(['locale' => 'bn'])->get(route('panel.diag_referrers.index'))->assertSee('এই মাসে ১ টি বিল, ২ টি টেস্ট')->assertSee('সব মিলিয়ে ২ টি বিল, ৩ টি টেস্ট')->assertSee('৪.৩.১');

        // Shut: no rate, no reckoning, from no address.
        $this->get(route('panel.diag_referrers.rates'))->assertNotFound();
        $this->get(route('panel.diag_referrers.statement', $doctor))->assertNotFound();
        $this->get(route('panel.diag_referrers.look', $doctor))->assertRedirect(route('panel.diag_referrers.show', $doctor));
        $this->post(route('panel.diag_referrers.rates.add'), ['how' => 'percent', 'percent' => '10', 'starts_on' => '2027-01-01'])->assertSessionHasErrors('form');
        $this->post(route('panel.diag_referrers.reckon', $doctor), ['until' => '2027-01-12', 'seen' => 0, 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('form');
        $this->assertSame([0, 0], [DiagReferrerRate::query()->count(), DiagReferral::query()->count()]);

        // Named on a bill: he goes out of use, not away.
        $this->delete(route('panel.diag_referrers.destroy', $doctor))->assertSessionHas('error');
        $this->put(route('panel.diag_referrers.update', $doctor), ['name' => 'ডা. আহমেদ', 'state' => 'off'])->assertSessionHasNoErrors();
        $this->assertSame([], Referrers::options($this->centre));
        $this->assertCount(1, Referrers::options($this->centre, (string) $doctor->id));
        $spare = $this->doctor('ডা. ভুলে লেখা');
        $this->delete(route('panel.diag_referrers.destroy', $spare))->assertRedirect(route('panel.diag_referrers.index'));
        $this->assertSame(1, DiagReferrer::query()->count());
        $this->assertSame(2, Party::query()->whereIn('id', [$doctor->party_id, $spare->party_id])->count());
    }

    public function test_the_narrowest_and_newest_rate_counts(): void
    {
        $this->openFees('2026-12-01');
        [$blood, $xray] = [$this->test('নমুনা রক্ত', 500), $this->test('নমুনা এক্স-রে', 700, 'xray')];
        [$a, $b] = [$this->doctor(), $this->doctor('ডা. নমুনা দুই')];
        $pick = fn (DiagReferrer $d, $test, string $day = '2027-01-12') => ReferralRates::pick(ReferralRates::all($this->centre), (string) $d->id, (string) $test->id, $test->kind, $day)?->rateLabel();
        $this->assertNull($pick($a, $blood));

        $this->rate(['percent' => '5']);
        $this->rate(['percent' => '7', 'starts_on' => '2027-01-10']);
        $this->assertSame(['৭%', '৫%', null], [$pick($a, $blood), $pick($a, $blood, '2027-01-09'), $pick($a, $blood, '2026-12-31')]);
        $this->rate(['tests' => 'k:blood', 'percent' => '12.5']);
        $this->assertSame(['১২.৫%', '৭%'], [$pick($a, $blood), $pick($a, $xray)]);
        $this->rate(['tests' => (string) $blood->id, 'how' => 'each', 'each' => '50']);
        $this->assertSame('প্রতি টেস্টে ৳৫০.০০', $pick($a, $blood));
        // What was agreed with him himself comes first.
        $this->rate(['referrer_id' => (string) $b->id, 'percent' => '20']);
        $this->assertSame(['২০%', '২০%', '৭%'], [$pick($b, $blood), $pick($b, $xray), $pick($a, $xray)]);

        $this->refused('before_opinion', fn () => $this->rate(['starts_on' => '2026-11-30']));
        $this->refused('gone', fn () => $this->rate(['referrer_id' => (string) Str::uuid()]));
        $this->refused('test', fn () => $this->rate(['tests' => (string) Str::uuid()]));
        $this->post(route('panel.diag_referrers.rates.add'), ['how' => 'percent', 'percent' => '', 'starts_on' => '2027-01-01'])->assertSessionHasErrors('percent');
        $this->post(route('panel.diag_referrers.rates.add'), ['how' => 'percent', 'percent' => '১০১', 'starts_on' => '2027-01-01'])->assertSessionHasErrors('percent');
        $this->post(route('panel.diag_referrers.rates.add'), ['how' => 'percent', 'percent' => '১৫', 'starts_on' => '২০২৭-০১-১২'])->assertSessionHasNoErrors();
        $this->assertSame('১৫%', $pick($a, $xray));
        $this->whole($this->get(route('panel.diag_referrers.rates')))->assertSee('১২.৫%')->assertSee('দল: রক্ত');
        $this->whole($this->withSession(['locale' => 'en'])->get(route('panel.diag_referrers.rates')))->assertSee('for each test');

        // More than was paid for a test is never owed.
        $this->assertSame([5000, 3000, 333], [ReferralRates::fee(50000, null, 5000), ReferralRates::fee(3000, null, 5000), ReferralRates::fee(3333, 1000, null)]);
    }

    public function test_reckoned_once_less_the_discount_and_given_in_parts(): void
    {
        $this->openFees();
        [$blood, $xray] = [$this->test('নমুনা রক্ত', 500), $this->test('নমুনা এক্স-রে', 700, 'xray')];
        [$doctor, $other] = [$this->doctor(), $this->doctor('ডা. নমুনা দুই')];
        $by = ['referrer_id' => (string) $doctor->id];
        $this->rate(['percent' => '10']);

        // 1200 less 120: 450 + 630, all ready and paid.
        $this->ready($this->bill([$blood, $xray], $by + ['less' => 12000, 'less_why' => 'poor']));
        // Not ready, not paid whole, of another doctor, of nobody, dropped.
        $this->bill([$blood], $by);
        $half = $this->ready($this->bill([$xray], $by + ['whole' => false, 'paid' => 30000]));
        $this->ready($this->bill([$blood], ['referrer_id' => (string) $other->id]));
        $this->ready($this->bill([$blood]));

        $all = Referrals::preview($this->centre, $doctor, '2027-01-12');
        $this->assertSame([10800, 0, 2, 1], [$all['total'], $all['no_rate'], $all['waiting'], count($all['rows'])]);
        $page = $this->whole($this->get(route('panel.diag_referrers.look', [$doctor, 'until' => '২০২৭-০১-১২'])))->assertSee('৳১০৮.০০')->assertSee('বিল ১')->assertDontSee('নমুনা রক্ত');
        $this->whole($this->withSession(['locale' => 'en'])->get(route('panel.diag_referrers.look', $doctor)));
        $this->withSession(['locale' => 'bn']);
        $this->assertStringContainsString('name="seen" value="10800"', (string) $page->getContent());

        $key = (string) Str::uuid();
        $send = ['until' => '2027-01-12', 'seen' => '10800', 'form_key' => $key];
        $this->post(route('panel.diag_referrers.reckon', $doctor), ['seen' => '5'] + $send)->assertSessionHasErrors('until');
        $this->post(route('panel.diag_referrers.reckon', $doctor), $send)->assertSessionHasNoErrors();
        $this->post(route('panel.diag_referrers.reckon', $doctor), $send)->assertSessionHasNoErrors();
        $one = DiagReferral::query()->sole();
        $this->assertSame([10800, -10800, 10800], [$one->total_paisa, $this->ledger('5948'), $this->ledger('2010')]);
        $this->assertSame((string) $doctor->party_id, (string) $one->voucher->party_id);
        $this->refused('nothing', fn () => $this->reckon($doctor));
        $this->whole($this->get(route('panel.diag_referrers.referral', $one)))->assertSee('বিল ১')->assertDontSee('নমুনা রক্ত');

        // Paid whole later: it comes with the next one.
        Bills::take($half, ['account_id' => $this->till(), 'form_key' => (string) Str::uuid()], $this->by());
        $this->assertSame(7000, $this->reckon($doctor)->total_paisa);
        $this->assertSame(17800, Referrals::owed($this->centre, $doctor));

        // Given in parts, never more than is owed.
        $form = ['amount' => '১০০', 'account_id' => $this->till(), 'day' => '2027-01-12', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.diag_referrers.give', $doctor), ['amount' => '178.01'] + $form)->assertSessionHasErrors('amount');
        $this->post(route('panel.diag_referrers.give', $doctor), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.diag_referrers.give', $doctor), $form)->assertSessionHasNoErrors();
        $this->assertSame([7800, 7800], [Referrals::owed($this->centre, $doctor), $this->ledger('2010')]);
        $pay = DiagReferralPay::query()->sole();
        $this->whole($this->get(route('panel.diag_referrers.slip', $pay)))->assertSee('৳১০০.০০')->assertDontSee('বিল');
        $this->whole($this->get(route('panel.diag_referrers.show', $doctor)))->assertSee('৳৭৮.০০');
        $this->whole($this->withSession(['locale' => 'en'])->get(route('panel.diag_referrers.show', $doctor)));
        $this->withSession(['locale' => 'bn']);

        $page = (string) $this->whole($this->get(route('panel.diag_referrers.statement', $doctor)))->assertSee('বিল ১')->assertSee('৳৭৮.০০')->getContent();
        $this->assertStringNotContainsString('নমুনা রক্ত', $page);
        $csv = $this->get(route('panel.diag_referrers.statement', [$doctor, 'export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString('বিল', $csv);
        $this->assertStringNotContainsString('নমুনা রক্ত', $csv);

        // The change log and the words of the books say who and when, never how much and never which test.
        $log = Ids::without(AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'health.diagnostic.referrer.%')->get()->toJson(JSON_UNESCAPED_UNICODE));

        foreach (['108', '১০৮', '10800', 'নমুনা রক্ত', '17800'] as $word) {
            $this->assertStringNotContainsString($word, $log);
        }

        $this->assertStringNotContainsString('নমুনা রক্ত', Voucher::query()->whereIn('voucher_type', ['referral_fee', 'referral_fee_pay'])->with('lines')->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_what_was_dropped_later_comes_off_the_next_time(): void
    {
        $this->openFees();
        [$blood, $xray] = [$this->test('নমুনা রক্ত', 500), $this->test('নমুনা এক্স-রে', 700, 'xray')];
        $doctor = $this->doctor();
        $by = ['referrer_id' => (string) $doctor->id];
        $this->rate(['percent' => '10']);
        $first = $this->ready($this->bill([$blood, $xray], $by));
        $one = $this->reckon($doctor);
        $this->assertSame(12000, $one->total_paisa);

        $line = $first->lines()->where('test_id', $xray->id)->sole();
        Ready::unmark($this->centre, $first, [(string) $line->id], $this->by());
        Bills::drop($line->fresh(), ['account_id' => $this->till(), 'form_key' => (string) Str::uuid()], $this->by());
        // Alone it is below zero: nothing is written, it waits.
        $this->refused('below', fn () => $this->reckon($doctor));
        $this->whole($this->get(route('panel.diag_referrers.look', $doctor)))->assertSee('আগের হিসাব থেকে বাদ')->assertDontSee('name="seen"', false);

        $this->ready($this->bill([$xray, $blood], $by));
        $two = $this->reckon($doctor);
        $this->assertSame([5000, 17000], [$two->total_paisa, $this->ledger('2010')]);
        $this->assertSame(-7000, DiagReferralLine::query()->where('kind', 'back')->sole()->fee_paisa);
        $this->refused('nothing', fn () => $this->reckon($doctor));

        // The earlier one stays while something of it came off in the later one.
        $this->refused('later_first', fn () => Referrals::undo($one, 'ভুল হয়েছিল', $this->by()));
        Referrals::undo($two, 'ভুল হয়েছিল', $this->by());
        Referrals::undo($one, 'ভুল হয়েছিল', $this->by());
        $this->refused('undone', fn () => Referrals::undo($one->fresh(), 'ভুল হয়েছিল', $this->by()));
        $this->assertSame([0, 0], [$this->ledger('2010'), $this->ledger('5948')]);
        // All of it can be counted anew: 500 + 1200.
        $this->assertSame(17000, $this->reckon($doctor)->total_paisa);

        // More discount later lowers it too.
        Bills::less($first->fresh(), ['less' => 10000, 'why' => 'known', 'account_id' => $this->till(), 'form_key' => (string) Str::uuid()], $this->by(), true);
        $this->assertSame(-1000, Referrals::preview($this->centre, $doctor, '2027-01-12')['total']);
    }

    public function test_money_first_also_from_the_page_of_the_voucher_and_what_is_owed_stays_when_it_is_shut(): void
    {
        $this->openFees();
        $doctor = $this->doctor();
        $this->rate(['how' => 'each', 'each' => '50']);
        $this->ready($this->bill([$this->test('নমুনা রক্ত', 500)], ['referrer_id' => (string) $doctor->id]));
        $one = $this->reckon($doctor);
        $pay = $this->give($doctor, 20);

        $this->post(route('panel.diag_referrers.undo', $one), ['reason' => 'ভুল হয়েছিল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.vouchers.reverse', $one->voucher_id), ['reason' => 'ভুল হয়েছিল']);
        $this->assertSame(['owed', 3000], [$one->fresh()->state, $this->ledger('2010')]);

        // Shut: nothing new, but what is owed can be given and taken back.
        ReferralGates::shut(DiagReferralGate::query()->notShut()->sole(), 'পরীক্ষার জন্য', $this->signInAdmin());
        $this->asOwner();
        $this->refused('shut', fn () => Referrals::preview($this->centre, $doctor, '2027-01-12'));
        $this->refused('shut', fn () => $this->rate());
        $this->whole($this->get(route('panel.diag_referrers.show', $doctor)))->assertSee('৳৩০.০০')->assertSee('নতুন করে হিসাব করা এখন বন্ধ আছে')->assertDontSee('name="until"', false);
        $this->give($doctor, 30);
        $this->assertSame(0, Referrals::owed($this->centre, $doctor));

        // From the page of the voucher the row follows.
        $last = DiagReferralPay::query()->where('paisa', 3000)->sole();
        $this->post(route('panel.vouchers.reverse', $last->voucher_id), ['reason' => 'ভুল হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(['undone', 3000], [$last->fresh()->state, Referrals::owed($this->centre, $doctor)]);
        $this->post(route('panel.diag_referrers.undo_pay', $pay), ['reason' => 'ভুল হয়েছিল'])->assertSessionHasNoErrors();
        Vouchers::reverse($one->voucher->fresh(), 'ভুল হয়েছিল', $this->by());
        $this->assertSame(['undone', 0, false], [$one->fresh()->state, $this->ledger('5948'), DiagReferralLine::query()->sole()->stands]);
        $this->whole($this->get(route('panel.diag_referrers.show', $doctor)));
    }

    public function test_walls_and_keys(): void
    {
        $this->openFees();
        $doctor = $this->doctor();
        $rate = $this->rate(['how' => 'each', 'each' => '50']);
        $this->ready($this->bill([$this->test('নমুনা রক্ত', 500)], ['referrer_id' => (string) $doctor->id]));
        $one = $this->reckon($doctor);
        $pay = $this->give($doctor, 20);
        $pages = [route('panel.diag_referrers.show', $doctor), route('panel.diag_referrers.referral', $one), route('panel.diag_referrers.slip', $pay), route('panel.diag_referrers.statement', $doctor)];

        // The desk writes bills, but does not see this.
        $this->asCentreStaff();
        foreach ([...$pages, route('panel.diag_referrers.index'), route('panel.diag_referrers.rates')] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get(route('panel.vouchers.show', $one->voucher_id))->assertStatus(403);

        // Nor on the page of the person or in the journal.
        foreach ([route('panel.parties.show', $doctor->party_id), route('panel.parties.index'), route('panel.vouchers.index')] as $url) {
            $page = $this->get($url);
            $page->isOk() && $page->assertDontSee('৳৩০.০০')->assertDontSee('৳৫০.০০')->assertDontSee('৳২০.০০');
        }

        // Who may look changes nothing.
        $this->asCentreStaff('data_entry', [], ['health.diagnostic.referrer.view']);
        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertDontSee('name="reason"', false)->assertDontSee('name="amount"', false);
        }
        $this->post(route('panel.diag_referrers.give', $doctor), [])->assertForbidden();
        $this->delete(route('panel.diag_referrers.rates.remove', $rate))->assertForbidden();

        // Another centre finds none of it.
        $this->signInOwner('diagnostic');
        foreach ($pages as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->get(route('panel.diag_referrers.index'))->assertOk()->assertDontSee($doctor->name);
        $this->delete(route('panel.diag_referrers.rates.remove', $rate))->assertNotFound();
        $this->post(route('panel.diag_referrers.undo', $one), ['reason' => 'ভুল হয়েছিল'])->assertNotFound();
        $this->assertTrue($one->fresh()->stands());
    }
}
