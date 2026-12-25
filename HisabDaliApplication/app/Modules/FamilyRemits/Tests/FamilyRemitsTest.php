<?php

namespace App\Modules\FamilyRemits\Tests;

use App\Models\Voucher;
use App\Modules\Family\Support\FamilyBook;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\Family\Support\Levels;
use App\Modules\Family\Tests\FamilySetup;
use App\Modules\FamilyRemits\Models\FamilyRemit;
use App\Modules\FamilyRemits\Support\RemitBook;
use App\Modules\FamilyRemits\Support\Remits;
use App\Modules\FamilyRemits\Support\RemitUses;
use App\Modules\HomeSavings\Support\Savings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M53.04 Money from abroad: writing, the incentive, what it went to, correcting and taking back, papers and who may. Today is 24 December 2026. Added by hand (batch 33). */
class FamilyRemitsTest extends TestCase
{
    use FamilySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFamily();
        $this->as(null);
    }

    private function form(array $change = []): array
    {
        return $change + ['sum' => '30000', 'incentive' => '', 'sender' => 'm:'.$this->member[Levels::LOOK]->id, 'new_name' => '', 'day' => '2026-12-01', 'account' => $this->homeAccount('1020'), 'way' => 'bank', 'words' => '', 'form_key' => (string) Str::uuid()];
    }

    private function remit(array $change = []): FamilyRemit
    {
        $this->post(route('panel.family_remits.store'), $this->form($change))->assertSessionHasNoErrors()->assertRedirect();

        return FamilyRemit::query()->withoutGlobalScope('business')->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    /** @return array{0: int, 1: int, 2: int} came, used, left */
    private function sums(FamilyRemit $remit): array
    {
        $one = RemitBook::one($this->home, $remit->refresh());

        return [$one['came'], $one['used'], $one['left']];
    }

    // ------------------------------------------------------------- writing

    public function test_money_and_its_incentive_go_to_one_heading_in_two_lines(): void
    {
        $form = $this->form(['sum' => '৫০,০০০', 'incentive' => '১২৫০', 'country' => 'সৌদি-গোপন', 'currency' => 'SAR', 'foreign_sum' => '১৫৩০.৫', 'fee' => '15', 'words' => 'কথা-গোপন', 'way' => 'exchange',
            'purposes' => [['name' => 'ঋণ-গোপন', 'sum' => '২০০০০'], ['name' => '', 'sum' => '']]]);
        $this->post(route('panel.family_remits.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.family_remits.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(1, FamilyRemit::query()->withoutGlobalScope('business')->count());

        $remit = Remits::query($this->home)->firstOrFail();
        $lines = $remit->voucher->lines()->with('account')->get();
        $this->assertSame([['4070', 50000_00], ['4070', 1250_00], ['1020', 51250_00]], $lines->map(fn ($l) => [$l->account->code, (int) $l->amount_paisa])->all());
        $this->assertSame(-51250_00, $this->homeBooks('4070'));
        $this->assertSame([1250_00, 'SAR', '1530.5', [['name' => 'ঋণ-গোপন', 'paisa' => 20000_00]]], [$remit->said('incentive_paisa'), $remit->said('currency'), rtrim((string) $remit->said('foreign_sum'), '0'), $remit->purposes()]);

        $this->get(route('panel.family_remits.show', $remit))->assertOk()->assertSee('আব্বাস')->assertSee('সৌদি-গোপন')->assertSee(Money::show(1250_00))->assertSee('ঋণ-গোপন');
        $this->get(route('panel.family_remits.index'))->assertOk()->assertSee('আব্বাস')->assertSee(Money::show(51250_00));

        // Nothing of it stands open but what the books say.
        foreach (['family_remits', 'audit_logs', 'notifications', 'voucher_lines', 'ledger_lines', 'ledger_entries', 'vouchers'] as $table) {
            $all = (string) json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE);
            foreach (['গোপন', '1530', 'SAR', 'প্রণোদনা'] as $secret) {
                $this->assertStringNotContainsString($secret, $all, $table);
            }
        }
        foreach (['family_remits', 'audit_logs'] as $table) {
            $this->assertStringNotContainsString('5125000', (string) json_encode(DB::table($table)->get()));
        }
    }

    public function test_a_new_name_becomes_a_person_once_and_a_sender_must_be_said(): void
    {
        $a = $this->remit(['sender' => '', 'new_name' => 'মামা জসিম']);
        $b = $this->remit(['sender' => '', 'new_name' => 'মামা  জসিম']);
        $this->assertNotNull($a->party_id);
        $this->assertSame($a->party_id, $b->party_id);
        $this->assertSame('মামা জসিম', $a->sender());
        $this->post(route('panel.family_remits.store'), $this->form(['sender' => '']))->assertSessionHasErrors('sender');
        $this->post(route('panel.family_remits.store'), $this->form(['sender' => 'm:'.Str::uuid()]))->assertSessionHasErrors('sender');
        $this->post(route('panel.family_remits.store'), $this->form(['purposes' => [['name' => 'বাজার', 'sum' => '30001']]]))->assertSessionHasErrors('purposes');
        $this->post(route('panel.family_remits.store'), $this->form(['foreign_sum' => '100']))->assertSessionHasErrors('currency');
        $this->post(route('panel.family_remits.store'), $this->form(['day' => '2026-12-25']))->assertSessionHasErrors('day');
        $this->post(route('panel.family_remits.store'), $this->form(['account' => $this->homeAccount('5130')]))->assertSessionHasErrors('account');
        $this->assertSame(2, FamilyRemit::query()->withoutGlobalScope('business')->count());
    }

    public function test_it_is_never_counted_as_given_by_a_member_too(): void
    {
        $this->remit();
        $this->assertSame([], FamilyBook::given($this->home, FamilyRights::mine(), '2026-12-01', '2026-12-31'));
        $this->get(route('panel.family_costs.index'))->assertOk()->assertSee('বিদেশ থেকে আসা টাকা এখানে ধরা হয়নি');
    }

    // ------------------------------------------------------------- what it went to

    public function test_the_oldest_money_is_used_first_and_an_entry_may_be_split(): void
    {
        $first = $this->remit(['sum' => '1000', 'day' => '2026-12-01']);
        $second = $this->remit(['sum' => '2000', 'day' => '2026-12-10']);
        $food = $this->familyCost('5130', 700_00, null, day: '2026-12-11');
        $doctor = $this->familyCost('5170', 900_00, null, day: '2026-12-12');

        $this->assertSame(700_00, RemitUses::tick($this->home, (string) $food->id, $this->homeUserId));
        $this->assertSame(900_00, RemitUses::tick($this->home, (string) $doctor->id, $this->homeUserId));
        $this->assertSame([[1000_00, 1000_00, 0], [2000_00, 600_00, 1400_00]], [$this->sums($first), $this->sums($second)]);
        // Ticking again adds nothing.
        $this->assertSame(900_00, RemitUses::tick($this->home, (string) $doctor->id, $this->homeUserId));
        $this->assertSame(3, DB::table('family_remit_uses')->count());

        // Never more than what is left, and never from money that came later.
        $rent = $this->familyCost('5100', 5000_00, null, day: '2026-12-13');
        $this->assertSame(1400_00, RemitUses::tick($this->home, (string) $rent->id, $this->homeUserId));
        $this->assertSame([2000_00, 2000_00, 0], $this->sums($second));
        $early = $this->familyCost('5130', 100_00, null, day: '2026-12-05');
        $this->remit(['sum' => '500', 'day' => '2026-12-20']);
        $this->assertSame(0, RemitUses::tick($this->home, (string) $early->id, $this->homeUserId));

        $this->get(route('panel.family_remits.show', $second))->assertOk()->assertSee('মোট '.Money::show(5000_00).'-এর একটা অংশ');
        RemitUses::untick($this->home, (string) $rent->id);
        $this->assertSame(1400_00, $this->sums($second)[2]);
    }

    public function test_savings_and_a_loan_paid_back_can_be_ticked_many_at_once(): void
    {
        $remit = $this->remit(['sum' => '20000']);
        $saving = Savings::save($this->home, null, ['kind' => 'goal', 'name' => 'জমির টাকা', 'target_paisa' => 100000_00, 'from_on' => '2026-12-02', 'first_paisa' => 3000_00, 'first_on' => '2026-12-02', 'account_id' => $this->homeAccount('1020')], $this->homeUserId);
        $lender = $this->homeParty('মহাজন');
        $loan = \App\Modules\HomeLending\Support\Lending::add($this->home, ['side' => 'borrowed', 'party_id' => $lender->id, 'amount_paisa' => 5000_00, 'day' => '2026-11-20', 'account_id' => $this->homeAccount('1010')], $this->homeUserId);
        \App\Modules\HomeLending\Support\Lending::back($loan, ['amount_paisa' => 2000_00, 'day' => '2026-12-03', 'account_id' => $this->homeAccount('1010')], $this->homeUserId);
        $this->familyCost('5130', 1500_00, $this->child, 'মাছ-কেনা', day: '2026-12-04');
        // Paid from the own pocket: no money of the family left.
        \App\Modules\Family\Support\FamilyCosts::cost($this->home, FamilyRights::mine(), ['head' => $this->homeAccount('5170'), 'paisa' => 800_00, 'day' => '2026-12-05', 'words' => 'পকেট', 'from' => 'pocket', 'pocket_of' => (string) $this->head->id, 'for' => null], $this->homeUserId);

        $rows = RemitBook::outgoing($this->home, '2026-12-01', '2026-12-31');
        $this->assertSame([1500_00, 2000_00, 3000_00], array_column($rows, 'open'));
        $this->get(route('panel.family_remits.ticks'))->assertOk()->assertSee('মাছ-কেনা')->assertSee('ঋণ শোধ')->assertDontSee('পকেট');
        $this->post(route('panel.family_remits.ticks.store'), [])->assertSessionHasErrors('vouchers');
        $this->post(route('panel.family_remits.ticks.store'), ['month' => '2026-12', 'vouchers' => [...array_column($rows, 'id'), (string) Str::uuid()]])->assertSessionHasNoErrors()->assertSessionHas('success');

        $one = RemitBook::one($this->home, $remit->refresh());
        $this->assertSame(['সঞ্চয়' => 3000_00, 'ঋণ শোধ' => 2000_00, 'বাজার ও খাবার' => 1500_00], array_column($one['heads'], 'paisa', 'name'));
        $this->assertSame([3000_00, 13500_00], [$one['put_away'], $one['left']]);
        $this->assertSame([], RemitBook::outgoing($this->home, '2026-12-01', '2026-12-31'));
        $this->assertSame(3000_00, Savings::held($saving));

        $all = RemitBook::report($this->home, '2026-12-01', '2026-12-31');
        $this->assertSame([20000_00, 6500_00, 13500_00, ['2026-12' => 20000_00], ['bank' => 20000_00]], [$all['came'], $all['used'], $all['left'], $all['months'], $all['ways']]);
        $this->get(route('panel.family_remits.report'))->assertOk()->assertSee('আব্বাস')->assertSee('ঋণ শোধ');
        $this->get(route('panel.family_remits.report', ['sender' => 'm:'.$this->head->id]))->assertOk()->assertDontSee('ঋণ শোধ');
    }

    public function test_a_bill_paid_later_counts_under_what_it_was_for(): void
    {
        $remit = $this->remit();
        $shop = $this->homeParty('দোকানদার');
        $bill = \App\Modules\IncomeExpense\Support\CategoryVouchers::record($this->home, 'expense', ['voucher_date' => '2026-12-03', 'party_id' => $shop->id, 'lines' => [['account_id' => $this->homeAccount('5130'), 'amount_paisa' => 600_00], ['account_id' => $this->homeAccount('5170'), 'amount_paisa' => 300_00]], 'payments' => []], $this->homeUserId);
        $paid = Vouchers::create($this->home, 'supplier_payment', ['voucher_date' => '2026-12-04', 'party_id' => $shop->id, 'ref_voucher_id' => $bill->id], [['line_kind' => 'account', 'account_id' => $this->homeAccount('2010'), 'amount_paisa' => 900_00, 'side' => 'debit', 'party_id' => $shop->id], ['line_kind' => 'payment', 'account_id' => $this->homeAccount('1010'), 'amount_paisa' => 900_00, 'side' => 'credit']], $this->homeUserId);
        // The bill itself moved no money yet.
        $this->assertSame([(string) $paid->id], array_column(RemitBook::outgoing($this->home, '2026-12-01', '2026-12-31'), 'id'));
        RemitUses::tick($this->home, (string) $paid->id, $this->homeUserId);
        $this->assertSame(['বাজার ও খাবার' => 600_00, 'চিকিৎসা' => 300_00], array_column(RemitBook::one($this->home, $remit)['heads'], 'paisa', 'name'));
    }

    public function test_the_tick_on_the_two_forms(): void
    {
        // Without such money the forms say nothing of it.
        $this->get(route('panel.family_costs.create'))->assertOk()->assertDontSee('from_abroad');
        $remit = $this->remit();
        $this->get(route('panel.family_costs.create'))->assertOk()->assertSee('from_abroad')->assertDontSee('name="from_abroad" value="1" class="mt-1" checked', false);
        $this->get(route('panel.home_money.create'))->assertOk()->assertSee('from_abroad');
        $this->get(route('panel.home_money.create', ['kind' => 'income']))->assertOk()->assertDontSee('from_abroad');

        $this->post(route('panel.family_costs.store'), $this->costForm(['sum' => '500', 'from_abroad_asked' => '1', 'from_abroad' => '1']))->assertSessionHasNoErrors();
        $this->post(route('panel.family_costs.store'), $this->costForm(['sum' => '300', 'from_abroad_asked' => '1']))->assertSessionHasNoErrors();
        $this->post(route('panel.home_money.store'), ['kind' => 'expense', 'amount' => '200', 'heading' => $this->homeAccount('5170'), 'account_id' => $this->homeAccount('1010'), 'day' => 'today', 'family_for' => 'common', 'form_key' => (string) Str::uuid(), 'from_abroad_asked' => '1', 'from_abroad' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(700_00, $this->sums($remit)[1]);

        // Put right: the tick goes with the entry, and can be taken off on the form.
        $cost = Voucher::query()->where('voucher_type', 'expense')->where('total_paisa', 500_00)->firstOrFail();
        $this->get(route('panel.family_costs.edit', $cost))->assertOk()->assertSee('name="from_abroad" value="1" class="mt-1" checked', false);
        $this->put(route('panel.family_costs.update', $cost), $this->costForm(['sum' => '450', 'from_abroad_asked' => '1', 'from_abroad' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(650_00, $this->sums($remit)[1]);
        $cost = Voucher::query()->where('status', 'posted')->where('voucher_type', 'expense')->where('total_paisa', 450_00)->firstOrFail();
        $this->put(route('panel.family_costs.update', $cost), $this->costForm(['sum' => '450', 'words' => 'আর নয়', 'from_abroad_asked' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(200_00, $this->sums($remit)[1]);

        $this->post(route('panel.family_remits.setting'), ['remit_tick' => '1'])->assertSessionHasNoErrors();
        $this->get(route('panel.family_costs.create'))->assertOk()->assertSee('name="from_abroad" value="1" class="mt-1" checked', false);
        // The switch of the shares keeps the other one.
        \App\Modules\Family\Support\Family::saveShares($this->home, true, []);
        $this->assertTrue(\App\Modules\Family\Support\Family::setting($this->home->refresh(), 'remit_tick', false));
    }

    // ------------------------------------------------------------- correcting and taking back

    public function test_a_corrected_or_undone_cost_takes_its_tick_along(): void
    {
        $remit = $this->remit(['sum' => '1000']);
        $cost = $this->familyCost('5130', 800_00, null);
        RemitUses::tick($this->home, (string) $cost->id, $this->homeUserId);

        // On the general page of expenses: less, then more; what was ticked never says more than it was.
        $lines = fn (int $paisa) => \App\Modules\IncomeExpense\Support\CategoryVouchers::build('expense', ['voucher_date' => '2026-12-24', 'lines' => [['account_id' => $this->homeAccount('5130'), 'amount_paisa' => $paisa]], 'payments' => [['account_id' => $this->homeAccount('1010'), 'amount_paisa' => $paisa]]]);
        $cost = Vouchers::correct($cost, 'লেখায় ভুল ছিল তাই', ...[...$lines(300_00), $this->homeUserId]);
        $this->assertSame([1000_00, 300_00, 700_00], $this->sums($remit));
        $cost = Vouchers::correct($cost, 'লেখায় ভুল ছিল তাই', ...[...$lines(900_00), $this->homeUserId]);
        $this->assertSame([1000_00, 300_00, 700_00], $this->sums($remit));

        Vouchers::reverse($cost, 'ভুল লেখা হয়েছিল তাই', $this->homeUserId);
        $this->assertSame([1000_00, 0, 1000_00], $this->sums($remit));
    }

    public function test_putting_the_money_right_keeps_the_page_and_fits_the_ticks(): void
    {
        $remit = $this->remit(['sum' => '1000', 'incentive' => '25', 'country' => 'ওমান']);
        $old = (string) $remit->voucher_id;
        foreach ([[600_00, '2026-12-05'], [400_00, '2026-12-06']] as [$paisa, $day]) {
            RemitUses::tick($this->home, (string) $this->familyCost('5130', $paisa, null, day: $day)->id, $this->homeUserId);
        }
        $this->get(route('panel.family_remits.edit', $remit))->assertOk()->assertSee('ওমান');

        // Only who sent it changed: the entry stays as it is.
        $this->put(route('panel.family_remits.update', $remit), $this->form(['sum' => '1000', 'incentive' => '25', 'sender' => 'm:'.$this->head->id]))->assertSessionHasNoErrors();
        $this->assertSame([$old, (string) $this->head->id], [(string) $remit->refresh()->voucher_id, $remit->member_id]);

        $this->put(route('panel.family_remits.update', $remit), $this->form(['sum' => '৭০০', 'incentive' => '']))->assertSessionHasNoErrors();
        $this->assertNotSame($old, (string) $remit->refresh()->voucher_id);
        $this->assertNull($remit->said('incentive_paisa'));
        $this->assertSame([700_00, 700_00, 0], $this->sums($remit));
        $this->assertSame(-700_00, $this->homeBooks('4070'));

        // Taken back: the costs stay and are free again.
        $this->post(route('panel.family_remits.undo', $remit), ['why' => 'wrong'])->assertSessionHasNoErrors();
        $this->assertSame([], RemitBook::all($this->home));
        $this->assertSame(0, $this->homeBooks('4070'));
        $this->assertCount(2, RemitBook::outgoing($this->home, '2026-12-01', '2026-12-31'));
        $this->get(route('panel.family_remits.show', $remit))->assertOk()->assertSee('আগেই বাদ দেওয়া হয়েছে');
        $this->put(route('panel.family_remits.update', $remit), $this->form())->assertSessionHasErrors('form');
        $this->get(route('panel.family_remits.print', $remit))->assertNotFound();
    }

    public function test_an_entry_of_the_own_book_gets_its_sender(): void
    {
        $voucher = $this->homeEntry('income', '4070', 2500_00, '2026-12-02', '1010', 'কাকা পাঠিয়েছেন');
        $other = $this->homeEntry('income', '4030', 100_00);
        $this->get(route('panel.family_remits.index'))->assertOk()->assertSee('কে পাঠিয়েছেন বলা হয়নি')->assertSee(Money::show(2500_00));
        $this->post(route('panel.family_remits.adopt'), ['voucher' => $other->id])->assertNotFound();
        $this->post(route('panel.family_remits.adopt'), ['voucher' => $voucher->id])->assertRedirect();
        $remit = Remits::query($this->home)->firstOrFail();
        $this->put(route('panel.family_remits.update', $remit), $this->form(['sum' => '2500', 'day' => '2026-12-02', 'account' => $this->homeAccount('1010'), 'words' => 'কাকা পাঠিয়েছেন', 'sender' => '', 'new_name' => 'কাকা']))->assertSessionHasNoErrors();
        $this->assertSame([(string) $voucher->id, 'কাকা'], [(string) $remit->refresh()->voucher_id, $remit->sender()]);
        $this->assertSame([], Remits::unnamed($this->home));
    }

    // ------------------------------------------------------------- papers

    public function test_the_text_and_the_papers_for_who_sent_it(): void
    {
        $remit = $this->remit(['sum' => '3000']);
        RemitUses::tick($this->home, (string) $this->familyCost('5170', 1200_00, null, 'গোপন-অসুখ', day: '2026-12-05')->id, $this->homeUserId);

        $text = RemitBook::letter($remit->load(['member', 'party', 'voucher']), RemitBook::one($this->home, $remit), false);
        $this->assertStringContainsString('প্রিয় আব্বাস', $text);
        $this->assertStringContainsString('চিকিৎসা', $text);
        $this->assertStringNotContainsString('৳', $text);
        $this->get(route('panel.family_remits.show', [$remit, 'sums' => 1]))->assertOk()->assertSee('চিকিৎসা '.Money::show(1200_00));

        $this->get(route('panel.family_remits.print', $remit))->assertOk()->assertSee(Money::show(1200_00))->assertSee(Money::show(1800_00))->assertDontSee('গোপন-অসুখ');
        $this->get(route('panel.family_remits.print', [$remit, 'words' => 1]))->assertOk()->assertSee('গোপন-অসুখ');
        foreach (['panel.family_remits.export', 'panel.family_remits.report.print', 'panel.family_remits.report.export'] as $page) {
            $this->get(route($page, $page === 'panel.family_remits.export' ? [$remit] : []))->assertOk();
        }
    }

    public function test_every_page_in_english(): void
    {
        $remit = $this->remit(['country' => 'Oman', 'currency' => 'OMR', 'foreign_sum' => '100', 'incentive' => '5']);
        $this->familyCost('5130', 100_00, null);
        $this->withSession(['locale' => 'en']);

        foreach ([route('panel.family_remits.index'), route('panel.family_remits.create'), route('panel.family_remits.show', $remit), route('panel.family_remits.edit', $remit), route('panel.family_remits.ticks'), route('panel.family_remits.report'), route('panel.family_remits.print', $remit)] as $url) {
            $this->assertDoesNotMatchRegularExpression('/family(_remits)?\.[a-z_]+/', strip_tags((string) $this->get($url)->assertOk()->getContent()), $url);
        }
    }

    // ------------------------------------------------------------- who may

    public function test_odd_input_does_not_break_the_form(): void
    {
        foreach (['x', [['a' => 'b']], [['name' => ['x'], 'sum' => ['x']]]] as $purposes) {
            $this->from('/panel/family_remits/create')->post('/panel/family_remits', ['sum' => ['x'], 'sender' => ['x'], 'account' => ['x'], 'form_key' => ['x'], 'purposes' => $purposes])->assertRedirect('/panel/family_remits/create');
            $this->get('/panel/family_remits/create')->assertOk();
        }
    }

    public function test_who_may(): void
    {
        $remit = $this->remit();
        $cost = $this->familyCost('5130', 100_00, null);

        // Who sent it reads it with the level "look", and writes nothing.
        $this->as(Levels::LOOK);
        $this->get(route('panel.family_remits.show', $remit))->assertOk()->assertSee(Money::show(30000_00))->assertDontSee(route('panel.family_remits.edit', $remit));
        $this->get(route('panel.family_remits.export', $remit))->assertOk();
        foreach (['create', 'ticks'] as $page) {
            $this->get(route('panel.family_remits.'.$page))->assertForbidden();
        }
        $this->post(route('panel.family_remits.store'), $this->form())->assertForbidden();
        $this->post(route('panel.family_remits.ticks.store'), ['vouchers' => [$cost->id]])->assertForbidden();
        $this->post(route('panel.family_remits.undo', $remit), ['why' => 'wrong'])->assertForbidden();

        foreach ([Levels::OWN, Levels::OWN_SHARED] as $level) {
            $this->as($level);
            foreach ([route('panel.family_remits.index'), route('panel.family_remits.show', $remit), route('panel.family_remits.edit', $remit), route('panel.family_remits.print', $remit), route('panel.family_remits.export', $remit), route('panel.family_remits.report'), route('panel.family_remits.report.export'), route('panel.family_remits.ticks')] as $url) {
                $this->get($url)->assertForbidden();
            }
            // The tick is not offered, and one that is sent all the same does nothing.
            $this->get(route('panel.family_costs.create'))->assertOk()->assertDontSee('from_abroad');
            $this->post(route('panel.family_costs.store'), $this->costForm(['sum' => '50', 'family_for' => $this->member[$level]->id, 'from_abroad_asked' => '1', 'from_abroad' => '1']))->assertSessionHasNoErrors();
        }
        $this->assertSame(0, DB::table('family_remit_uses')->count());

        ['user' => $other, 'business' => $theirs] = $this->signInOwner('family');
        $this->openBusinessAs($other, $theirs);
        $this->get(route('panel.family_remits.show', $remit))->assertNotFound();
        $this->assertSame(0, RemitUses::tick($theirs, (string) $cost->id, (string) $other->id));
    }
}
