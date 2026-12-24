<?php

namespace App\Modules\CoopPassbook\Tests;

use App\Models\Voucher;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopLoans\Tests\LoanSetup;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Leaving;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopMembers\Support\Shares;
use App\Modules\CoopPassbook\Models\CoopStatement;
use App\Modules\CoopPassbook\Support\Passbook;
use App\Modules\CoopPassbook\Support\SocietyReport;
use App\Modules\CoopPassbook\Support\Statements;
use App\Modules\CoopSavings\Support\Collect;
use App\Modules\CoopSavings\Support\Rates;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M49.04 Passbook, statements by SMS and the report of the society. Added by hand (batch 30). */
class PassbookTest extends TestCase
{
    use LoanSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCoop();
    }

    private function saves(int $member, int $taka, string $day = '2026-12-23', int $fine = 0): void
    {
        Collect::take($this->coop, [(string) $this->members[$member]->getKey() => array_filter(['main' => $taka * 100, 'fine' => $fine * 100])], ['account_id' => $this->coopCash, 'day' => $day, 'key' => (string) Str::uuid()], $this->coopUserId);
    }

    private function joins(int $member, string $day = '2026-12-23'): Voucher
    {
        CoopSettings::save($this->coop, ['kind' => 'unregistered', 'fee_paisa' => 50_00, 'share_prices' => [['from' => '2026-01-01', 'paisa' => 100_00]]]);

        return Shares::take($this->coop, $this->members[$member], ['day' => $day, 'account_id' => $this->coopCash, 'key' => (string) Str::uuid(), 'fee' => 50_00, 'count' => 3], $this->coopUserId);
    }

    /** Days, words and what stands after each line. */
    private function book(array $book): array
    {
        return $book['lines']->map(fn (object $l) => [$l->day, $l->words, $l->saving, $l->shares, $l->loan])->all();
    }

    public function test_the_passbook_is_the_ledger_line_by_line(): void
    {
        $this->joins(1, '2026-12-01');
        $this->saves(1, 200, '2026-12-05', 10);
        $this->openGate();
        $loan = $this->given();
        MemberLoans::take($loan, $this->money(550_00), $this->coopUserId);
        $party = $this->members[1];
        $book = Passbook::of($party, '2026-12-02', '2026-12-31', true);
        $this->assertSame([0, 300_00, 0], array_values($book['before']));
        $this->assertSame([['2026-12-05', 'সঞ্চয় জমা', 200_00, 300_00, 0], ['2026-12-23', 'ঋণ দেওয়া', 200_00, 300_00, 5000_00], ['2026-12-23', 'ঋণের কিস্তি', 200_00, 300_00, 4500_00]], $this->book($book));
        $this->assertSame([10_00, 5000_00, 550_00], [$book['lines'][0]->fine, $book['lines'][1]->loan_out, $book['lines'][2]->loan_in]);
        // The same as the books, and as the parts say of themselves.
        $now = Passbook::now($party);
        $this->assertSame(array_values($now), array_values($book['after']));
        $this->assertSame([-$this->coopBooks('2200', $party), -$this->coopBooks('3060', $party), $this->coopBooks('1120', $party)], array_values($now));
        $this->assertSame([Savings::balance($party), MemberLoans::principal($party)], [$now['saving'], $now['loan']]);
        $lines = MemberLoans::lines($party, '2026-12-01', '2026-12-31');
        $this->assertSame([$lines->sum('out'), $lines->sum('in')], [$book['lines']->sum('loan_out'), $book['lines']->sum('loan_in')]);
        $all = Passbook::of($party, Passbook::FIRST, '2026-12-31', true)['lines'];
        $this->assertSame(['ভর্তি ফি, শেয়ার কেনা', 50_00], [$all[0]->words, $all[0]->fee]);
        // Without the right to see loans nothing of them is there.
        $this->assertSame([['2026-12-05', 'সঞ্চয় জমা', 200_00, 300_00, 0]], $this->book(Passbook::of($party, '2026-12-02', '2026-12-31', false)));
        $this->assertSame(0, Passbook::now($party, false)['loan']);
    }

    public function test_only_what_is_new_goes_on_after_the_last_print(): void
    {
        $party = $this->members[1];
        $this->saves(1, 200);
        $this->get(route('panel.coop_passbook.print', [$party, 'new' => 1]))->assertOk()->assertSee('সঞ্চয় জমা')->assertSee('ছাপা হয়ে গেছে');
        $this->post(route('panel.coop_passbook.printed', $party), ['until' => Passbook::since($party, null, true)['last']])->assertSessionHas('success');
        $this->coopClock('2026-12-24 11:00');
        $this->get(route('panel.coop_passbook.print', [$party, 'new' => 1]))->assertOk()->assertSee('নতুন কিছু লেখা হয়নি')->assertDontSee('ছাপা হয়ে গেছে');
        // Written later for an earlier day: it still comes after what was printed.
        $this->saves(1, 100, '2026-12-10');
        $book = Passbook::since($party, Members::row($party)->passbook_printed_at, true);
        $this->assertSame([200_00, [['2026-12-10', 'সঞ্চয় জমা', 300_00, 0, 0]], 300_00], [$book['before']['saving'], $this->book($book), $book['after']['saving']]);
        // Written and undone before the next print: nothing to print. What was printed already is taken back with a line of its own.
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'coop_saving')->where('voucher_date', '2026-12-10')->sole(), 'ভুল করে লেখা হয়েছিল', $this->coopUserId);
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'coop_saving')->where('voucher_date', '2026-12-23')->sole(), 'ভুল করে লেখা হয়েছিল', $this->coopUserId);
        $book = Passbook::since($party, Members::row($party)->passbook_printed_at, true);
        $this->assertSame(['বাতিল: সঞ্চয় জমা'], $book['lines']->pluck('words')->all());
        $this->assertSame(0, $book['after']['saving']);
        $this->post(route('panel.coop_passbook.printed', $party), ['until' => '2030-01-01'])->assertSessionHasErrors('until');
    }

    public function test_the_pages_and_who_may_see_them(): void
    {
        $this->joins(1);
        $this->saves(1, 200, '2026-12-23', 10);
        $party = $this->members[1];
        $this->get(route('panel.coop_passbook.index'))->assertOk()->assertSee('আব্দুল করিম')->assertSee('৳২০০');
        $this->get(route('panel.coop_passbook.index', ['q' => '১']))->assertOk()->assertSee('আব্দুল করিম')->assertDontSee('রহিমা বেগম');
        $this->get(route('panel.coop_passbook.show', $party))->assertOk()->assertSee('ভর্তি ফি, শেয়ার কেনা')->assertSee('জরিমানা ৳১০');
        $this->get(route('panel.coop_passbook.show', [$party, 'period' => 'custom', 'from' => '2026-12-31', 'to' => '2026-12-01']))->assertOk()->assertSee('শেষের তারিখ শুরুর তারিখের আগে');

        foreach (['a5', 'a4'] as $paper) {
            $this->get(route('panel.coop_passbook.print', [$party, 'paper' => $paper]))->assertOk()->assertSee('সদস্যের স্বাক্ষর');
        }

        // Collects, sees passbooks but no loans, sends nothing.
        $this->asCoopStaff('data_entry', ['core.party.party.view']);
        $html = $this->get(route('panel.coop_passbook.show', $party))->assertOk()->assertSee('ঋণের অংশ দেখার অনুমতি আপনার নেই')->getContent();
        $this->assertDoesNotMatchRegularExpression('/1711000501|১৭১১০০০৫০১/u', $html);
        $this->get(route('panel.coop_passbook.print', [$party, 'new' => 1]))->assertOk()->assertDontSee('ছাপা হয়ে গেছে');
        $this->post(route('panel.coop_passbook.printed', $party), ['until' => '2026-12-23 04:00:00'])->assertForbidden();
        $this->get(route('panel.coop_passbook.sms'))->assertForbidden();
        $this->asCoopStaff('viewer');
        $this->get(route('panel.coop_passbook.index'))->assertForbidden();
        $this->get(route('panel.coop_report.index'))->assertForbidden();
        $this->asCoopOwner();
        $other = new Party(['name' => 'একজন ক্রেতা']);
        $other->forceFill(['business_id' => $this->coop->getKey()])->save();
        $this->get(route('panel.coop_passbook.show', $other))->assertNotFound();
    }

    private function agree(int ...$members): void
    {
        foreach ($members as $n) {
            Members::update($this->coop, $this->members[$n], ['sms_ok' => true], $this->coopUserId);
        }
    }

    /** @return list<string> */
    private function pick(int ...$members): array
    {
        return array_map(fn (int $n) => (string) $this->members[$n]->getKey(), $members);
    }

    public function test_the_account_by_sms_is_looked_at_first_and_goes_only_to_who_agreed(): void
    {
        $this->joins(1);
        $this->saves(1, 200);
        $this->agree(1, 2, 5);
        $this->get(route('panel.coop_passbook.sms'))->assertOk()->assertSee('রাজি হননি')->assertSee('মোবাইল নেই');
        $this->post(route('panel.coop_passbook.sms.send'), ['pick' => $this->pick(1, 2, 3, 5)])->assertOk()->assertSee('নমুনা সঞ্চয় সমিতি: সদস্য ১। সঞ্চয় ৳২০০, শেয়ার ৳৩০০। তারিখ ২৩-১২-২০২৬')->assertSee('২ জনের কাছে')->assertSee('SMS কম আছে');
        $this->post(route('panel.coop_passbook.sms.send'), ['pick' => $this->pick(1), 'yes' => '1'])->assertSessionHasErrors('pick');
        $this->assertSame(0, SmsMessage::query()->count());
        SmsWallet::credit($this->coop, 50, 'purchase');
        $this->post(route('panel.coop_passbook.sms.send'), ['pick' => $this->pick(1, 2, 3, 5), 'yes' => '1'])->assertSessionHas('success');
        $this->post(route('panel.coop_passbook.sms.send'), ['pick' => $this->pick(1, 2, 3, 5), 'yes' => '1'])->assertSessionHasErrors('pick');
        $this->assertEqualsCanonicalizing(['+8801711000501', '+8801711000502'], SmsMessage::query()->pluck('mobile')->all());
        $this->assertSame([2, CoopStatement::SENT], [CoopStatement::query()->count(), CoopStatement::query()->first()->state]);
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'community.association.passbook.sms')->whereRaw("(coalesce(summary, '') || coalesce(meta::text, '')) ~ '২০০|20000|1711'")->count());
        // The list of SMS does not tell it to somebody who may not see passbooks.
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('সঞ্চয় ৳২০০');
        $this->asCoopStaff('manager', ['community.association.passbook.view']);
        $this->get(route('panel.sms.index'))->assertOk()->assertDontSee('সঞ্চয় ৳২০০')->assertSee('দেখার অনুমতি নেই');
        $this->get(route('panel.sms.index', ['q' => 'সঞ্চয়']))->assertOk()->assertDontSee('+8801711000501');
        $this->coopClock('2026-12-24 22:00');
        $this->asCoopOwner();
        $this->post(route('panel.coop_passbook.sms.send'), ['pick' => $this->pick(1), 'yes' => '1'])->assertSessionHasErrors('pick');
    }

    public function test_who_may_only_send_does_not_read_the_sums(): void
    {
        $this->saves(1, 200);
        Members::update($this->coop, $this->members[1], ['sms_ok' => true], $this->coopUserId);
        SmsWallet::credit($this->coop, 10, 'adjust');
        $look = fn () => $this->post(route('panel.coop_passbook.sms.send'), ['pick' => $this->pick(1)])->assertOk();
        $look()->assertSee('৳২০০');
        $this->asCoopStaff('data_entry', ['community.association.loan.view'], ['community.association.passbook.sms']);
        $look()->assertDontSee('৳২০০')->assertSee(__('coop_passbook.hidden'));
    }

    public function test_by_itself_only_when_switched_on_and_once_a_month(): void
    {
        $this->agree(1, 2);
        SmsWallet::credit($this->coop, 1, 'purchase');
        $this->coopClock('2027-01-01 10:00');
        $this->assertSame(0, Statements::run());
        $this->post(route('panel.coop_passbook.sms.monthly'), ['sms_monthly' => '1'])->assertSessionHas('success');
        $this->coopClock('2027-01-01 07:00');
        $this->assertSame(0, Statements::run());
        $this->coopClock('2027-01-01 10:00');
        // Not enough for both: the rest waits and the owner is told once.
        $this->assertSame(1, Statements::run());
        $this->assertSame(0, Statements::run());
        $this->assertSame(1, Notification::query()->where('type', 'coop.sms_empty')->where('channel', Notification::IN_APP)->count());
        SmsWallet::credit($this->coop, 20, 'purchase');
        $this->coopClock('2027-01-02 10:00');
        $this->assertSame([1, 0], [Statements::run(), Statements::run()]);
        $this->coopClock('2027-01-10 10:00');
        $this->assertSame(0, Statements::run());
        $this->coopClock('2027-02-01 10:00');
        $this->assertSame(2, Statements::run());
        $this->assertSame(4, CoopStatement::query()->where('monthly', true)->count());
    }

    public function test_the_society_by_month_equals_the_books(): void
    {
        $this->joins(1, '2026-11-15');
        $this->saves(1, 200, '2026-11-20', 10);
        $this->saves(2, 300, '2026-12-05');
        $this->saves(3, 999, '2026-12-05');
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'coop_saving')->where('total_paisa', 999_00)->sole(), 'ভুল করে লেখা হয়েছিল', $this->coopUserId);
        $this->openGate();
        MemberLoans::take($this->given(), $this->money(550_00), $this->coopUserId);
        Members::end($this->coop, $this->members[4], '2026-12-10', null);
        $months = SocietyReport::months($this->coop, '2026-11-01', '2026-12-23');
        $this->assertSame(['2026-11', '2026-12'], array_column($months, 'key'));
        $pick = fn (int $i, string ...$keys) => array_map(fn (string $k) => $months[$i][$k], $keys);
        $this->assertSame([5, 200_00, 0, 200_00, 300_00, 50_00, 10_00], $pick(0, 'members', 'saving_in', 'saving_out', 'saving', 'share', 'fee', 'fine'));
        $this->assertSame([4, 300_00, 0, 500_00, 5000_00, 500_00, 4500_00, 50_00], $pick(1, 'members', 'saving_in', 'saving_out', 'saving', 'loan_given', 'loan_back', 'loan', 'charge'));
        $this->assertSame([-$this->coopBooks('2200'), -$this->coopBooks('3060'), $this->coopBooks('1120'), $this->coopBooks('1010')], $pick(1, 'saving', 'share', 'loan', 'money'));
        // Everything that came and went is the change of the money.
        $sum = fn (string $k) => array_sum(array_column($months, $k));
        $this->assertSame($months[1]['money'], 10000_00 + $sum('saving_in') - $sum('saving_out') + $months[1]['share'] + $sum('fee') + $sum('fine') + $sum('charge') + $sum('other_income') - $sum('cost') - $sum('loan_given') + $sum('loan_back'));
        $this->get(route('panel.coop_report.index'))->assertOk()->assertSee('সমিতির মাসের হিসাব')->assertSee('৳৪,৫০০');
        $this->get(route('panel.coop_report.index', ['print' => 1]))->assertOk()->assertSee('নমুনা সঞ্চয় সমিতি');
        $this->get(route('panel.coop_report.index', ['export' => 'xlsx']))->assertOk();
    }

    public function test_a_member_with_savings_a_running_rate_or_a_loan_cannot_leave(): void
    {
        $this->joins(1);
        $this->saves(1, 200);
        Rates::many($this->coop, $this->pick(1), 200_00, 'weekly', '2026-12-23', $this->coopUserId);
        $this->openGate();
        $this->given();
        $this->assertEqualsCanonicalizing(['savings', 'shares', 'loan', 'plan'], array_keys(Leaving::open($this->members[1])));
        $this->get(route('panel.coop_members.show', $this->members[1]))->assertOk()->assertSee('সঞ্চয়ের হার শেষ করে দিন')->assertSee('ঋণের বাকি আদায় করুন')->assertSee('সঞ্চয়ের টাকা ফেরত দিন');
        $this->post(route('panel.coop_members.end', $this->members[1]), ['day' => '2026-12-23'])->assertSessionHasErrors('end');
        $this->assertSame([], Leaving::open($this->members[2]));
        // Nor through the page of parties, where another role would be left.
        $this->members[3]->allRoles()->create(['role_key' => 'customer']);
        $this->given(['party_id' => (string) $this->members[3]->getKey()]);
        $this->put(route('panel.parties.update', $this->members[3]), ['name' => 'জসিম উদ্দিন', 'mobile' => '01711000503', 'roles' => ['customer']])->assertSessionHasErrors('roles');
        $this->assertContains('member', $this->members[3]->refresh()->roleKeys());
        // Who owes nothing may lose the role there.
        $this->members[2]->allRoles()->create(['role_key' => 'customer']);
        $this->put(route('panel.parties.update', $this->members[2]), ['name' => 'রহিমা বেগম', 'mobile' => '01711000502', 'roles' => ['customer']])->assertSessionHasNoErrors();
        $this->assertSame(['customer'], $this->members[2]->refresh()->roleKeys());
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $this->joins(1);
        $this->saves(1, 200, '2026-12-23', 10);
        $this->agree(1);
        $party = $this->members[1];

        foreach (['bn', 'en'] as $lang) {
            $this->withSession(['locale' => $lang]);

            foreach ([route('panel.coop_passbook.index'), route('panel.coop_passbook.show', $party), route('panel.coop_passbook.print', $party), route('panel.coop_passbook.print', [$party, 'new' => 1, 'paper' => 'a4']), route('panel.coop_passbook.sms'), route('panel.coop_report.index'), route('panel.coop_report.index', ['print' => 1])] as $url) {
                $this->words($this->get($url)->assertOk()->getContent(), $url);
            }

            $this->words($this->post(route('panel.coop_passbook.sms.send'), ['pick' => $this->pick(1)])->assertOk()->getContent(), 'sms');
        }
    }

    private function words(string $html, string $url): void
    {
        $this->assertDoesNotMatchRegularExpression('/(coop_passbook|coop_members|community_people|reports)\.[a-z]/', (string) preg_replace('/(name|href|action)="[^"]*"/', '', $html), $url);
        $this->assertDoesNotMatchRegularExpression('/@(if|else|end|allowed|foreach|include|unless|php|error|class)/', $html, $url);
    }
}
