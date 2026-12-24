<?php

namespace App\Modules\CoopLoans\Tests;

use App\Models\Voucher;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Models\CoopLoanPermit;
use App\Modules\CoopLoans\Support\LoanGate;
use App\Modules\CoopLoans\Support\LoanPermits;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M49.03 The pages: shut and open, a loan step by step with Bangla digits, who may do what, another society, words in both languages, and the admin's page. Added by hand (batch 30). */
class CoopLoanPagesTest extends TestCase
{
    use LoanSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCoop();
    }

    /** No lang key left on the page, and no phone number of a member. */
    private function clean(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $html = (string) preg_replace('/(href|action)="[^"]*"/', '', (string) $page->getContent());
        preg_match_all('/\bcoop_(?:loans|loan_permits|members)\.[a-z_.]+/', $html, $left);
        $this->assertSame([], $left[0]);
        $this->assertFalse(str_contains($html, '1711000501'), 'a mobile stands on the page');

        return $page;
    }

    private function form(array $with = []): array
    {
        return $with + ['party_id' => (string) $this->members[1]->getKey(), 'amount' => '৫,০০০', 'asked_on' => '2026-12-20', 'purpose' => 'দোকানের মাল', 'freq' => 'weekly', 'count' => '১০', 'charge_kind' => 'percent', 'charge' => '১০', 'guarantors' => [(string) $this->members[2]->getKey(), ''], 'form_key' => (string) Str::uuid()];
    }

    public function test_while_shut_the_page_says_why_and_no_form_pretends(): void
    {
        $page = $this->clean($this->get(route('panel.coop_loans.index')))->assertSee(__('coop_loans.shut.title'))->assertSee(__('coop_loans.shut.why.platform'))->assertSee(__('coop_loans.shut.send_title'))->assertDontSee(route('panel.coop_loans.create'));
        $this->assertStringNotContainsString('<form method="POST" action="'.route('panel.coop_loans.store'), (string) $page->getContent());
        $this->get(route('panel.coop_loans.create'))->assertRedirect(route('panel.coop_loans.index'));
        $this->post(route('panel.coop_loans.store'), $this->form())->assertSessionHasErrors('coop');
        $this->assertSame(0, CoopLoan::query()->count());

        // Shut after a request was written: every address refuses.
        $permit = $this->openGate();
        $loan = $this->asked();
        LoanPermits::shut($permit, 'কাগজে গরমিল', $this->admin());
        $this->clean($this->get(route('panel.coop_loans.show', $loan)))->assertDontSee('?do=approve')->assertSee(__('coop_loans.shut.why.shut'));
        $this->post(route('panel.coop_loans.approve', $loan), ['day' => '2026-12-22', 'words' => 'সভায় সবার মতে', 'total' => 5500_00])->assertSessionHasErrors('coop');
        $this->put(route('panel.coop_loans.update', $loan), $this->form())->assertSessionHasErrors('coop');
        $this->get(route('panel.coop_loans.edit', $loan))->assertRedirect();
        $loan->forceFill(['status' => CoopLoan::APPROVED, 'decided_on' => '2026-12-22'])->save();
        $this->post(route('panel.coop_loans.pay', $loan), ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'first_due_on' => '2026-12-30', 'told' => 1, 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('coop');
        $this->assertSame([0, CoopLoan::APPROVED], [Voucher::query()->where('voucher_type', 'loan_given')->count(), $loan->refresh()->status]);
    }

    public function test_a_loan_step_by_step_with_bangla_digits(): void
    {
        $this->openGate();
        $this->clean($this->get(route('panel.coop_loans.create', ['member' => $this->members[1]->getKey()])));
        $this->post(route('panel.coop_loans.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect();
        $loan = CoopLoan::query()->sole();
        $this->assertSame([5000_00, 500_00, 1000, 10, 1], [$loan->amount_paisa, $loan->charge_paisa, $loan->charge_bp, $loan->count, $loan->guarantors()->count()]);
        // The sums stand there in taka before anybody decides, and that nothing was checked is said.
        $this->clean($this->get(route('panel.coop_loans.show', $loan)))->assertSee('৳৫,৫০০')->assertSee('৳৫৫০')->assertSee(__('coop_loans.check.no_limits'));
        $this->clean($this->get(route('panel.coop_loans.show', $loan).'?do=approve'))->assertSee('name="total" value="550000"', false);
        $this->clean($this->get(route('panel.coop_loans.edit', $loan)))->assertSee('দোকানের মাল');
        $this->put(route('panel.coop_loans.update', $loan), $this->form(['count' => '5']))->assertSessionHasNoErrors();
        $this->post(route('panel.coop_loans.approve', $loan), ['day' => '2026-12-22', 'words' => 'সভায় সবার মতে', 'total' => 5500_00])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.coop_loans.show', $loan).'?do=pay'));
        $pay = ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'first_due_on' => '2026-12-30', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.coop_loans.pay', $loan), $pay)->assertSessionHasErrors(['told' => __('coop_loans.errors.told')]);
        $this->post(route('panel.coop_loans.pay', $loan), $pay + ['told' => 1])->assertSessionHasNoErrors();

        $this->coopClock('2026-12-30 17:00');
        $this->clean($this->get(route('panel.coop_loans.sheet')))->assertSee('৳১,১০০');
        $this->get(route('panel.coop_savings.index'))->assertOk()->assertSee(__('coop_loans.sheet.also', ['n' => '১']));
        $this->post(route('panel.coop_loans.sheet.save'), ['sums' => [(string) $loan->getKey() => '১,১০০'], 'day' => '2026-12-30', 'account_id' => $this->coopCash, 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(4400_00, MemberLoans::owed($this->members[1]));

        foreach (['take', 'close', 'let', 'undo'] as $do) {
            $this->clean($this->get(route('panel.coop_loans.show', $loan).'?do='.$do))->assertSee('coop_loans/'.$loan->getKey().'/'.$do);
        }

        $this->post(route('panel.coop_loans.take', $loan), $this->boxes(['sum' => '৫০০০']))->assertSessionHasErrors('sum');
        $this->post(route('panel.coop_loans.take', $loan), $this->boxes(['sum' => '৪০০']))->assertSessionHasNoErrors();
        $this->post(route('panel.coop_loans.let', $loan), $this->boxes(['charge' => '১০০', 'reason' => 'কমিটির মতে']))->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.coop_loans.show', $loan)))->assertSee('৳৩,৯০০');
        $this->post(route('panel.coop_loans.close', $loan), $this->boxes(['let_charge' => '৫০', 'reason' => '']))->assertSessionHasErrors('reason');
        $this->post(route('panel.coop_loans.close', $loan), $this->boxes(['let_charge' => '৫০', 'reason' => 'আগে শোধ']))->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [MemberLoans::owed($this->members[1]), $this->coopBooks('1120')]);
        // Undo the last one.
        $last = Voucher::query()->where('voucher_type', 'loan_collected')->orderByDesc('created_at')->orderByDesc('id')->first();
        $this->post(route('panel.coop_loans.undo', $loan), ['what' => 'v:'.$last->getKey(), 'reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.coop_loans.undo', $loan), ['what' => 'v:'.$last->getKey(), 'reason' => 'ভুল সদস্যের নামে লেখা'])->assertSessionHasNoErrors();
        $this->assertSame(3900_00, MemberLoans::owed($this->members[1]));
        $this->clean($this->get(route('panel.vouchers.show', $last)))->assertSee(route('panel.coop_loans.show', $loan));
        $this->clean($this->get(route('panel.coop_loans.print', $loan)))->assertSee('আব্দুল করিম')->assertSee('রহিমা বেগম');
        $this->get(route('panel.coop_members.show', $this->members[1]))->assertOk()->assertSee(__('coop_loans.member.title'));
    }

    /** @return array<string, mixed> */
    private function boxes(array $with): array
    {
        return $with + ['day' => '2026-12-30', 'account_id' => $this->coopCash, 'form_key' => (string) Str::uuid()];
    }

    public function test_every_page_in_english(): void
    {
        $this->openGate();
        $loan = $this->given(['guarantors' => [(string) $this->members[2]->getKey()]]);
        $asked = $this->asked(['party_id' => (string) $this->members[3]->getKey()]);
        app()->setLocale('en');
        $this->withSession(['locale' => 'en']);
        $this->coopClock('2027-01-10 10:00');
        $pages = [route('panel.coop_loans.index'), route('panel.coop_loans.create'), route('panel.coop_loans.edit', $asked), route('panel.coop_loans.settings'), route('panel.coop_loans.sheet', ['all' => 1]), route('panel.coop_loans.report'), route('panel.coop_loans.print', $loan), route('panel.coop_loans.show', $loan), route('panel.coop_loans.show', $asked)];

        foreach (['asked', 'running', 'closed', 'refused'] as $tab) {
            $pages[] = route('panel.coop_loans.index', ['tab' => $tab, 'q' => '1']);
        }

        foreach (['take', 'close', 'let', 'undo'] as $do) {
            $pages[] = route('panel.coop_loans.show', $loan).'?do='.$do;
        }

        foreach (['approve', 'refuse', 'withdraw'] as $do) {
            $pages[] = route('panel.coop_loans.show', $asked).'?do='.$do;
        }

        foreach ($pages as $page) {
            $this->clean($this->get($page));
        }

        // Both files hold the same words.
        foreach (['coop_loans', 'coop_loan_permits'] as $file) {
            $keys = fn (string $lang) => collect(Arr::dot(require base_path("app/Modules/CoopLoans/lang/{$lang}/{$file}.php")))->keys()->sort()->values()->all();
            $this->assertSame($keys('bn'), $keys('en'));
        }
    }

    public function test_search_with_bangla_digits_and_the_report_files(): void
    {
        $this->openGate();
        $this->given();
        $this->given(['party_id' => (string) $this->members[2]->getKey()]);
        $this->get(route('panel.coop_loans.index', ['tab' => 'running', 'q' => '২']))->assertOk()->assertSee('রহিমা বেগম')->assertDontSee('আব্দুল করিম');
        $this->get(route('panel.coop_loans.index', ['tab' => 'running', 'q' => 'করিম']))->assertOk()->assertSee('আব্দুল করিম')->assertDontSee('রহিমা বেগম');
        $this->clean($this->get(route('panel.coop_loans.report')))->assertSee('৳১০,০০০');
        $this->get(route('panel.coop_loans.report', ['export' => 'xlsx']))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('আব্দুল করিম', $this->get(route('panel.coop_loans.report', ['export' => 'csv']))->assertOk()->getContent());
    }

    public function test_rules_are_kept_and_can_be_emptied_again(): void
    {
        $this->put(route('panel.coop_loans.settings.save'), ['loan_times' => '৩', 'loan_most' => '৫০,০০০', 'loan_one' => 1, 'loan_guarantors' => '২'])->assertSessionHasNoErrors();
        $this->assertSame([3, 50000_00, true, 2], $this->rules());
        $this->put(route('panel.coop_loans.settings.save'), ['loan_times' => '', 'loan_most' => '', 'loan_guarantors' => ''])->assertSessionHasNoErrors();
        $this->assertSame([null, null, false, null], $this->rules());
    }

    /** @return list<mixed> */
    private function rules(): array
    {
        $set = CoopSettings::of($this->coop->refresh());

        return [$set['loan_times'], $set['loan_most_paisa'], $set['loan_one'], $set['loan_guarantors']];
    }

    public function test_who_may_do_what(): void
    {
        $this->openGate();
        $loan = $this->given();
        $asked = $this->asked(['party_id' => (string) $this->members[2]->getKey()]);
        $voucher = $loan->loan->firstVoucher;

        // Whoever writes sales and savings sees nothing of loans: not here, not in M13.05, not in the vouchers.
        $this->asCoopStaff('data_entry');
        $this->get(route('panel.coop_loans.index'))->assertForbidden();
        $this->get(route('panel.coop_loans.show', $loan))->assertForbidden();
        $this->get(route('panel.loans.index', ['tab' => 'given']))->assertOk()->assertDontSee($loan->loan->code);
        $this->get(route('panel.loans.show', $loan->loan))->assertNotFound();
        $this->get(route('panel.vouchers.show', $voucher))->assertForbidden();
        $this->get(route('panel.vouchers.index'))->assertOk()->assertDontSee($voucher->number);

        // The manager writes, pays and undoes, and has no word for the committee until the owner gives it.
        $this->asCoopStaff('manager');
        $this->get(route('panel.coop_loans.show', $asked))->assertOk()->assertDontSee('?do=approve')->assertSee(__('coop_loans.approve.no_right'));
        $this->post(route('panel.coop_loans.approve', $asked), ['day' => '2026-12-22', 'words' => 'সভায়', 'total' => 5500_00])->assertForbidden();
        $this->get(route('panel.loans.show', $loan->loan))->assertRedirect(route('panel.coop_loans.show', $loan));
        $this->get(route('panel.loans.money', $loan->loan))->assertRedirect(route('panel.coop_loans.show', $loan));
        $this->asCoopStaff('manager', without: ['community.association.loan.manage'], with: ['community.association.loan.approve']);
        $this->post(route('panel.coop_loans.approve', $asked), ['day' => '2026-12-22', 'words' => 'সভায়', 'total' => 5500_00])->assertSessionHasNoErrors();
        $this->assertSame(CoopLoan::APPROVED, $asked->refresh()->status);
        $this->post(route('panel.coop_loans.pay', $asked), [])->assertForbidden();
        $this->post(route('panel.coop_loans.undo', $loan), [])->assertForbidden();
        $this->post(route('panel.vouchers.reverse', $voucher), ['reason' => 'এখান থেকে বাতিলের চেষ্টা']);
        $this->assertTrue($voucher->refresh()->isPosted());
    }

    public function test_the_book_of_dues_and_the_phone_name_nobody_who_borrowed_to_others(): void
    {
        $this->openGate();
        $loan = $this->given();
        SyncEntities::flush();
        ModuleCatalog::flush();
        // The phone gets what is some seconds old.
        $this->coopClock('2026-12-23 11:30');
        $names = fn () => array_column(DuesBook::rows((string) $this->coop->getKey(), '2026-12-23'), 'party_name');
        $phone = function (): string {
            SyncGate::flush();

            return (string) $this->getJson(route('panel.api_sync_pull', ['entities' => 'loan,voucher,operation', 'limit' => 500]))->assertOk()->getContent();
        };
        $this->assertContains('আব্দুল করিম', $names());
        $this->assertStringContainsString($loan->loan->code, $phone());
        $this->asCoopStaff('data_entry');
        $this->assertNotContains('আব্দুল করিম', $names());
        $this->assertStringNotContainsString($loan->loan->code, $phone());
        $this->assertStringNotContainsString((string) $loan->loan->first_voucher_id, $phone());
    }

    public function test_another_society_finds_nothing(): void
    {
        $this->openGate();
        $loan = $this->given();
        $this->signInOwner('cooperative');

        foreach (['show', 'print', 'edit'] as $page) {
            $this->get(route('panel.coop_loans.'.$page, $loan))->assertNotFound();
        }

        $this->post(route('panel.coop_loans.take', $loan), $this->boxes(['sum' => '1', 'day' => '2026-12-23']));
        $this->assertSame(5500_00, MemberLoans::owed($this->members[1]));
        $this->get(route('panel.coop_loans.index'))->assertOk()->assertDontSee('আব্দুল করিম');
        // A shop has no such page.
        $this->signInOwner('retail');
        $this->assertContains($this->get(route('panel.coop_loans.index'))->getStatusCode(), [302, 403, 404]);
    }

    public function test_the_admin_writes_the_papers(): void
    {
        $shop = $this->signInOwner('retail')['business'];
        $admin = $this->admin();
        $this->actingAs($admin, 'admin');
        $this->freshAccess();
        $this->clean($this->get(route('admin.coop_loans.index')))->assertSee('নমুনা সঞ্চয় সমিতি')->assertSee(__('coop_loan_permits.platform.none'));
        $this->post(route('admin.coop_loans.platform'), ['given_by' => 'নমুনা আইনজীবী'])->assertSessionHasErrors(['number', 'issued_on', 'checked_by', 'words']);
        $paper = array_diff_key($this->paper(), ['kind' => 1, 'valid_until' => 1]);
        $this->post(route('admin.coop_loans.platform'), $paper)->assertSessionHasNoErrors();
        $this->clean($this->get(route('admin.coop_loans.show', $this->coop)))->assertSee(__('coop_loan_permits.business.cannot'));
        $this->post(route('admin.coop_loans.open', $this->coop), $this->paper(['valid_until' => '']))->assertSessionHasErrors('valid_until');
        $this->assertFalse(LoanGate::open($this->coop));
        $this->post(route('admin.coop_loans.open', $this->coop), $this->paper(['valid_until' => '2027-01-10']))->assertSessionHasNoErrors();
        $this->assertTrue(LoanGate::open($this->coop));

        foreach (['bn', 'en'] as $lang) {
            $this->withSession(['locale' => $lang]);
            app()->setLocale($lang);
            $this->clean($this->get(route('admin.coop_loans.show', $this->coop)))->assertSee(__('coop_loan_permits.business.can'));

            foreach (['open', 'ended', 'shut', 'none'] as $filter) {
                $page = $this->clean($this->get(route('admin.coop_loans.index', ['show' => $filter])));
                $filter === 'open' ? $page->assertSee('নমুনা সঞ্চয় সমিতি') : $page->assertDontSee('নমুনা সঞ্চয় সমিতি');
            }
        }

        $permit = CoopLoanPermit::query()->whereNotNull('business_id')->sole();
        $this->post(route('admin.coop_loans.shut', $permit), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.coop_loans.shut', $permit), ['reason' => 'কাগজে গরমিল'])->assertSessionHasNoErrors();
        $this->assertFalse(LoanGate::open($this->coop));
        // A business that is no association is not here.
        $this->get(route('admin.coop_loans.show', $shop))->assertNotFound();
    }

    public function test_an_admin_who_only_looks_and_people_of_the_panel_write_nothing(): void
    {
        $this->signInAdmin(['support']);
        $this->get(route('admin.coop_loans.index'))->assertOk()->assertDontSee(route('admin.coop_loans.platform'));
        $this->post(route('admin.coop_loans.platform'), $this->paper())->assertForbidden();
        $this->post(route('admin.coop_loans.open', $this->coop), $this->paper())->assertForbidden();
        $this->signInAdmin(['finance']);
        $this->get(route('admin.coop_loans.index'))->assertForbidden();
        Auth::guard('admin')->logout();
        $this->asCoopOwner();
        $this->assertNotSame(200, $this->post(route('admin.coop_loans.open', $this->coop), $this->paper())->getStatusCode());
        $this->assertSame(0, CoopLoanPermit::query()->count());
    }

    public function test_the_index_opens_without_any_data(): void
    {
        $this->signInOwner('cooperative');

        foreach (['index', 'sheet', 'report', 'settings'] as $page) {
            $this->clean($this->get(route('panel.coop_loans.'.$page)));
        }
    }
}
