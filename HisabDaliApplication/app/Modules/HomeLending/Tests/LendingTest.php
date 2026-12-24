<?php

namespace App\Modules\HomeLending\Tests;

use App\Models\Voucher;
use App\Modules\Home\Tests\HomeSetup;
use App\Modules\HomeLending\Support\Lending;
use App\Modules\HomeSavings\Support\HomeException;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Operations\Support\ScheduleJob;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M52.04 Money lent and borrowed at home, over the loans of M13.05. Added by hand (batch 32). */
class LendingTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHome();
    }

    private function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/(home_lending|home_savings|loans|ui)\.[a-z_]+/', preg_replace('/(href|action|src|name|id|for|class)="[^"]*"/', '', (string) $page->getContent()), 'a word is missing');

        return $page;
    }

    /** @param array<string, mixed> $more */
    private function lend(string $side = 'lent', array $more = []): Loan
    {
        return Lending::add($this->home, $more + ['side' => $side, 'new_name' => 'করিম', 'new_mobile' => '+8801711000777', 'amount_paisa' => 3000_00, 'day' => '2026-12-10', 'account_id' => $this->homeAccount('1010'), 'back' => 'once', 'return_on' => '2026-12-31', 'words' => 'মায়ের অপারেশনের জন্য',
            'form_key' => (string) Str::uuid()], $this->homeUserId);
    }

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail("Not refused: {$reason}");
        } catch (HomeException $e) {
            $this->assertSame([$reason, 'home_lending'], [$e->reason, $e->words]);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());
        }
    }

    public function test_lent_got_back_in_parts_and_settled_by_itself(): void
    {
        $key = (string) Str::uuid();
        $loan = $this->lend(more: ['form_key' => $key]);
        $this->assertSame((string) $loan->id, (string) $this->lend(more: ['form_key' => $key])->id);
        $this->assertSame([3000_00, 7000_00], [$this->homeBooks('1120'), $this->homeBooks('1010')]);
        $row = Lending::figures($this->home)['lent'][0];
        $this->assertSame([3000_00, '2026-12-31', false, 'করিম'], [$row['left'], $row['due'], $row['late'], $row['party']->name]);

        $pay = (string) Str::uuid();
        $form = ['amount_paisa' => 1000_00, 'day' => '2026-12-20', 'account_id' => $this->homeAccount('1030'), 'form_key' => $pay];
        $first = Lending::back($loan, $form, $this->homeUserId);
        $this->assertSame((string) $first->id, (string) Lending::back($loan, $form, $this->homeUserId)->id);
        $this->assertSame(2000_00, Lending::figures($this->home)['lent'][0]['left']);
        $this->assertSame(3000_00, Lending::figures($this->home, '2026-12-15')['lent'][0]['left']);
        $this->assertSame([], Lending::figures($this->home, '2026-12-01')['lent']);
        $this->refused('more', fn () => Lending::back($loan, ['amount_paisa' => 2000_01, 'form_key' => null] + $form, $this->homeUserId));
        $this->refused('before', fn () => Lending::back($loan, ['day' => '2026-12-09', 'form_key' => null] + $form, $this->homeUserId));

        Lending::back($loan, ['amount_paisa' => null, 'form_key' => null] + $form, $this->homeUserId);
        $this->assertTrue($loan->refresh()->isSettled());
        $this->assertSame([], Lending::figures($this->home)['lent']);
        $this->refused('settled', fn () => Lending::back($loan, ['form_key' => null] + $form, $this->homeUserId));

        Lending::undo($loan, $first, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);
        $this->assertFalse($loan->refresh()->isSettled());
        $this->assertSame(1000_00, Loans::balance($loan));
    }

    public function test_borrowed_from_before_moves_no_cash_and_parts_have_their_days(): void
    {
        $loan = $this->lend('borrowed', ['opening' => true, 'day' => '2026-09-15', 'account_id' => null, 'amount_paisa' => 10000_00, 'back' => 'parts', 'return_on' => null, 'parts' => 3, 'every' => 'monthly', 'first_on' => '2026-12-05']);
        $this->assertSame([-10000_00, 10000_00, 10000_00], [$this->homeBooks('2100'), $this->homeBooks('3030'), $this->homeBooks('1010')]);
        $this->assertSame(['2027-02-05', 3334_00, 3], [$loan->due_on->toDateString(), $loan->instalment_paisa, $loan->instalment_count]);
        $row = Lending::figures($this->home)['borrowed'][0];
        $this->assertSame(['2026-12-05', true], [$row['due'], $row['late']]);
        Lending::back($loan, ['amount_paisa' => 3334_00, 'day' => '2026-12-24', 'account_id' => $this->homeAccount('1010')], $this->homeUserId);
        $this->assertSame('2027-01-05', Lending::figures($this->home)['borrowed'][0]['due']);
    }

    public function test_letting_off_moves_no_money_and_can_be_undone(): void
    {
        $lent = $this->lend();
        $data = ['amount_paisa' => null, 'day' => '2026-12-24', 'sure' => true, 'words' => 'আর লাগবে না'];
        $this->refused('sure', fn () => Lending::letOff($lent, ['sure' => false] + $data, $this->homeUserId));
        $this->refused('more', fn () => Lending::letOff($lent, ['amount_paisa' => 3000_01] + $data, $this->homeUserId));
        Lending::letOff($lent, ['amount_paisa' => 1000_00] + $data, $this->homeUserId);
        $this->assertSame([2000_00, 1000_00, 7000_00], [$this->homeBooks('1120'), $this->homeBooks('5974'), $this->homeBooks('1010')]);
        $all = Lending::letOff($lent, $data, $this->homeUserId);
        $this->assertStringStartsWith('LW-', $all->number);
        $this->assertTrue($lent->refresh()->isSettled());

        // From the page of vouchers, not from here: the loan opens again.
        Vouchers::reverse($all, 'ভুল করে লেখা হয়েছিল', $this->homeUserId);
        $this->assertFalse($lent->refresh()->isSettled());
        $this->assertSame(2000_00, Loans::balance($lent));

        $borrowed = $this->lend('borrowed', ['new_name' => 'খালা', 'new_mobile' => null]);
        Lending::letOff($borrowed, $data, $this->homeUserId);
        $this->assertSame([0, -3000_00], [$this->homeBooks('2100'), $this->homeBooks('4989')]);
    }

    public function test_a_new_day_with_a_word_and_a_day_taken_away(): void
    {
        $loan = $this->lend();
        Lending::back($loan, ['amount_paisa' => 500_00, 'day' => '2026-12-20', 'account_id' => $this->homeAccount('1010')], $this->homeUserId);
        $this->refused('day_gone', fn () => Lending::newDay($loan, '2026-12-23', null, $this->homeUserId));
        Lending::newDay($loan, '2027-01-31', 'বেতন পেলে দেবে', $this->homeUserId);
        $loan->refresh();
        $this->assertSame('2027-01-31', Lending::figures($this->home)['lent'][0]['due']);
        $this->assertStringContainsString('বেতন পেলে দেবে', $loan->notes);
        $this->assertStringContainsString('মায়ের অপারেশনের জন্য', $loan->notes);
        $this->assertSame(1, DB::table('schedules')->where('schedule_type', 'loan_due')->where('status', 'active')->count());
        Lending::newDay($loan, null, null, $this->homeUserId);
        $this->assertNull(Lending::figures($this->home)['lent'][0]['due']);
        $this->assertSame(0, DB::table('schedules')->where('schedule_type', 'loan_due')->where('status', 'active')->count());
    }

    public function test_words_names_and_sums_stand_nowhere_open_and_the_notice_names_nobody(): void
    {
        $loan = $this->lend(more: ['amount_paisa' => 3456_00]);
        Lending::newDay($loan, '2026-12-30', 'হাসপাতাল থেকে ফিরে দেবে', $this->homeUserId);
        // The full page writes own words too.
        Loans::create($this->home, ['loan_kind' => 'borrowing', 'party_id' => $loan->party_id, 'name' => 'হৃদরোগের ঋণ', 'started_on' => '2026-12-01', 'amount_paisa' => 9876_00, 'account_id' => $this->homeAccount('1020'), 'interest_terms' => 'মাসে দুই টাকা', 'notes' => 'গোপন কথা', 'due_on' => '2026-12-27',
            'plan' => ['freq' => 'once', 'first_due_on' => '2026-12-27', 'instalment_paisa' => 9876_00, 'remind_before_days' => 3]], $this->homeUserId);
        $this->assertSame(['হৃদরোগের ঋণ'], Loan::query()->search('হৃদরোগ')->get()->pluck('name')->all());
        ScheduleJob::run();
        ReminderJob::run();
        $this->homeClock('2026-12-30 07:00');
        ReminderJob::run();
        $texts = Notification::query()->where('type', 'home.loan_due')->where('channel', Notification::IN_APP)->pluck('body')->all();
        $this->assertContains(__('schedules.news.home_get_today', [], 'bn'), $texts);
        $this->assertContains('একটা ধার ফেরত দেওয়ার দিন ২৭/১২/২০২৬।', $texts);
        $this->assertSame(0, Notification::query()->where('type', 'loan.due')->count());
        $this->assertStringContainsString('/panel/home_lending/', (string) Notification::query()->where('type', 'home.loan_due')->value('url'));

        $words = ['অপারেশন', 'হাসপাতাল', 'হৃদরোগ', 'দুই টাকা', 'গোপন'];
        foreach (['loans', 'operations', 'schedules', 'notifications', 'audit_logs', 'vouchers', 'voucher_lines', 'ledger_entries', 'ledger_lines'] as $table) {
            $all = json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE);
            foreach (in_array($table, ['schedules', 'notifications'], true) ? [...$words, 'করিম', '3456', '9876', '345600', '987600'] : $words as $word) {
                $this->assertStringNotContainsString($word, $all, $table.': '.$word);
            }
        }
        $log = json_encode(DB::table('audit_logs')->where('event', 'like', '%loan%')->get(), JSON_UNESCAPED_UNICODE);
        foreach (['করিম', '345600', '987600', '৩,৪৫৬', '৯,৮৭৬'] as $word) {
            $this->assertStringNotContainsString($word, $log, 'audit: '.$word);
        }
    }

    public function test_the_loans_of_a_shop_keep_their_words_and_their_notice(): void
    {
        $this->signInOwner('retail');
        $shop = \App\Support\Access\CurrentBusiness::get();
        \App\Modules\Ledger\Support\BusinessBooks::setUp($shop);
        $this->home = $shop;
        $loan = Loans::create($shop, ['loan_kind' => 'lending', 'party_id' => $this->homeParty()->id, 'name' => 'রফিকের ধার', 'started_on' => '2026-12-01', 'amount_paisa' => 100_00, 'account_id' => $this->homeAccount('1010'), 'notes' => 'সাধারণ কথা', 'due_on' => '2026-12-24',
            'plan' => ['freq' => 'once', 'first_due_on' => '2026-12-24', 'instalment_paisa' => 100_00]]);
        $this->assertSame(['রফিকের ধার', 'সাধারণ কথা'], array_values((array) DB::table('loans')->where('id', $loan->id)->first(['name', 'notes'])));
        ReminderJob::run();
        $this->assertStringContainsString('রফিক', (string) Notification::query()->where('type', 'loan.due')->value('body'));
    }

    public function test_the_pages_from_a_new_person_to_settled(): void
    {
        $this->complete($this->get(route('panel.home_lending.index')))->assertSee(__('home_lending.none.lent'))->assertSee(route('panel.loans.index'));
        $this->complete($this->get(route('panel.home_lending.create', ['side' => 'borrowed'])))->assertSee(__('home_lending.new.borrowed'));
        $form = ['side' => 'lent', 'amount' => '২,৫০০', 'new_name' => 'সালমা', 'new_mobile' => '০১৭১১০০০৮৮৮', 'day' => '2026-12-24', 'account_id' => $this->homeAccount('1010'), 'back' => 'once', 'return_on' => '2027-01-10', 'words' => '', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.home_lending.store'), ['new_name' => ''] + $form)->assertSessionHasErrors('party_id');
        $this->post(route('panel.home_lending.store'), ['return_on' => '2026-12-01'] + $form)->assertSessionHasErrors('return_on');
        $this->post(route('panel.home_lending.store'), ['back' => 'parts', 'parts' => '1'] + $form)->assertSessionHasErrors(['parts', 'every', 'first_on']);
        $this->post(route('panel.home_lending.store'), ['account_id' => ''] + $form)->assertSessionHasErrors('account_id');
        $this->assertSame([0, 0], [Loan::query()->count(), Party::query()->count()]);
        $this->post(route('panel.home_lending.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.home_lending.store'), $form)->assertSessionHasNoErrors();
        $loan = Loan::query()->sole();
        $this->post(route('panel.home_lending.store'), ['new_name' => 'অন্য কেউ', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('new_mobile');

        $page = $this->complete($this->get(route('panel.home_lending.show', $loan)));
        $page->assertSee('সালমা')->assertDontSee('1711000888')->assertSee(__('home_lending.message_text', ['name' => 'সালমা', 'sum' => '']));
        $this->complete($this->get(route('panel.home_lending.show', [$loan, 'sum' => 1])))->assertSee(__('home_lending.message_sum', ['sum' => '৳২,৫০০.০০']));
        $this->post(route('panel.home_lending.back', $loan), ['amount' => '৫০০', 'day' => '2026-12-24', 'account_id' => $this->homeAccount('1020'), 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post(route('panel.home_lending.day', $loan), ['return_on' => '2027-02-10', 'why' => 'কথা হয়েছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.home_lending.let_off', $loan), ['amount' => '', 'day' => '2026-12-24', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('sure');
        $this->post(route('panel.home_lending.let_off', $loan), ['amount' => '', 'sure' => '1', 'day' => '2026-12-24', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertSessionHas('success', __('home_lending.done.settled'));
        $let = Voucher::query()->where('voucher_type', 'loan_let_off')->sole();
        $this->get(route('panel.vouchers.show', $let))->assertOk()->assertSee(route('panel.home_lending.show', $loan));
        $this->get(route('panel.loans.show', $loan))->assertOk();
        $this->complete($this->get(route('panel.home_lending.index')))->assertSee(__('home_lending.over_list', ['n' => '১']));

        // The first entry cannot go before the later ones.
        $first = Voucher::query()->where('voucher_type', 'loan_given')->sole();
        $this->post(route('panel.home_lending.undo', [$loan, $first]), ['reason' => 'twice'])->assertSessionHasErrors('reason');
        $this->post(route('panel.home_lending.undo', [$loan, $let]), ['reason' => 'mistake'])->assertSessionHasNoErrors();
        $this->assertSame(2000_00, Loans::balance($loan->fresh()));
    }

    public function test_who_may_and_who_may_not_and_every_page_in_english(): void
    {
        $loan = $this->lend();
        $this->withSession(['locale' => 'en']);
        foreach ([route('panel.home_lending.index'), route('panel.home_lending.create'), route('panel.home_lending.show', $loan)] as $url) {
            $this->complete($this->get($url));
        }
        $home = $this->home;
        $this->signInStaff($home, 'viewer');
        $this->get(route('panel.home_lending.show', $loan))->assertOk()->assertDontSee(route('panel.home_lending.back', $loan));
        $this->get(route('panel.home_lending.create'))->assertForbidden();
        $this->post(route('panel.home_lending.let_off', $loan), [])->assertForbidden();
        $this->signInOwner('personal');
        $this->get(route('panel.home_lending.show', $loan))->assertNotFound();
        $this->get(route('panel.home_lending.index'))->assertOk()->assertDontSee('করিম');
    }
}
