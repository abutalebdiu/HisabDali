<?php

namespace App\Modules\CompanyDues\Tests;

use App\Models\Voucher;
use App\Modules\CompanyDues\Models\CompanyBonus;
use App\Modules\CompanyDues\Models\CompanyTerm;
use App\Modules\CompanyDues\Support\Bonuses;
use App\Modules\CompanyDues\Support\Companies;
use App\Modules\CompanyDues\Support\CompanyNews;
use App\Modules\FeedGoods\Tests\ShopSetup;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\PurchaseDues;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M60.03 What a shop owes a company, what of it is late, and commission: always the same as the ledger. Added by hand (batch 36). */
class CompanyDuesTest extends TestCase
{
    use RefreshDatabase;
    use ShopSetup;

    /** What the page of a company stands on, in taka; and that the parts are the whole. @return array{0: int, 1: int, 2: ?string, 3: int, 4: int} owed, late, next day, sum of that day, they owe */
    private function standing(CompanyTerm $company): array
    {
        $party = (string) $company->party_id;
        $a = Companies::accounts($this->business, collect([$company->fresh('party')]))[$party];
        $ledger = $this->owed($party);
        $this->assertSame([max(0, $ledger), max(0, -$ledger)], [$a['owed'], $a['they_owe']]);
        $this->assertSame($a['owed'], $a['other'] + array_sum(array_column($a['open'], 'left')), 'Purchases and the rest are the whole debt.');
        $rows = Companies::statement($this->business, $party);
        $this->assertSame($ledger, $rows === [] ? 0 : end($rows)['left'], 'The last line of the account is what is owed.');

        return [intdiv($a['owed'], 100), intdiv($a['late'], 100), $a['next_on'], intdiv($a['next_sum'], 100), intdiv($a['they_owe'], 100)];
    }

    /** @param array<string, mixed> $data */
    private function bonus(CompanyTerm $company, array $data): TestResponse
    {
        return $this->from(route('panel.company_dues.bonuses.create', $company->party_id))->post(route('panel.company_dues.bonuses.store', $company->party_id), $data + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'account_id' => $this->account('1010')]);
    }

    public function test_late_and_next_follow_the_days_agreed_through_payment_return_and_undoing(): void
    {
        $company = $this->company('সোনালী ফিড', 30);
        $party = (string) $company->party_id;
        $feed = $this->goods();
        $this->assertSame([0, 0, null, 0, 0], $this->standing($company));

        $first = $this->buy($party, $feed, '2026-11-10', '10', '3000'); // to pay by 10 December: late
        $second = $this->buy($party, $feed, '2026-11-25', '5', '3000'); // by 25 December
        $this->buy($party, $feed, '2026-12-20', '4', '3000'); // by 19 January
        $this->assertSame([57000, 30000, '2026-12-25', 15000, 0], $this->standing($company));

        // Money goes to the oldest first.
        $payment = $this->pay($party, '2026-12-12', '20000');
        $this->assertSame([37000, 10000, '2026-12-25', 15000, 0], $this->standing($company));
        // Two bags of the first purchase go back.
        $back = $this->giveBack($first, '2026-12-13', '2');
        $this->assertSame([31000, 4000, '2026-12-25', 15000, 0], $this->standing($company));
        Vouchers::reverse($back, 'ফেরত দেওয়া হয়নি আসলে', (string) $this->user->id);
        $this->assertSame([37000, 10000, '2026-12-25', 15000, 0], $this->standing($company));
        Vouchers::reverse($payment, 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $this->assertSame([57000, 30000, '2026-12-25', 15000, 0], $this->standing($company));

        // Other days agreed: the same purchases, other last days. The last day itself is not late.
        Companies::change($company, ['pays_in_days' => 42]);
        $this->assertSame([57000, 0, '2026-12-22', 30000, 0], $this->standing($company));
        Companies::change($company, ['pays_in_days' => null]);
        $this->assertSame([57000, 0, null, 0, 0], $this->standing($company));

        $this->clean($this->get(route('panel.company_dues.show', $party)))->assertSee('৳৫৭,০০০')->assertSee($second->number);
        $this->clean($this->get(route('panel.company_dues.index')))->assertSee('সোনালী ফিড');
    }

    public function test_goods_of_a_paid_purchase_given_back_and_too_much_paid(): void
    {
        $company = $this->company();
        $party = (string) $company->party_id;
        $feed = $this->goods();
        $first = $this->buy($party, $feed, '2026-11-01', '10', '3000');
        $this->pay($party, '2026-11-05', '30000');
        $this->buy($party, $feed, '2026-11-15', '3', '3000');
        $this->buy($party, $feed, '2026-12-10', '3', '3000');
        // Four bags of the paid purchase go back: 12,000 off what is owed. No purchase is open for it, so the oldest open one is less.
        $this->giveBack($first, '2026-12-12', '4');
        $this->assertSame([6000, 0, '2027-01-09', 6000, 0], $this->standing($company));

        // More than all of it paid: the company owes the shop.
        $this->pay($party, '2026-12-20', '7500');
        $this->assertSame([0, 0, null, 0, 1500], $this->standing($company));
        $this->clean($this->get(route('panel.company_dues.show', $party)))->assertSee('কোম্পানি আপনাকে দেবে ৳১,৫০০');
        $this->clean($this->get(route('panel.company_dues.index')))->assertSee('কোম্পানি আপনাকে দেবে');
        // The next purchase is less by that.
        $this->buy($party, $feed, '2026-12-21', '1', '3000');
        $this->assertSame([1500, 0, '2027-01-20', 1500, 0], $this->standing($company));
    }

    public function test_what_was_owed_from_before_has_no_last_day(): void
    {
        $company = $this->company();
        $party = (string) $company->party_id;
        \App\Modules\Ledger\Support\Posting::post(business: $this->business, date: '2026-10-01', lines: [['account' => '3030', 'debit' => 500000], ['account' => '2010', 'credit' => 500000, 'party_id' => $party]], source: $company->party, memo: 'শুরুর বাকি', rule: 'party.opening.v1', userId: (string) $this->user->id);
        $this->buy($party, $this->goods(), '2026-11-01', '1', '3000');
        $this->assertSame([8000, 3000, null, 0, 0], $this->standing($company));
        $this->clean($this->get(route('panel.company_dues.show', $party)))->assertSee('কেনার বাইরের দেনা: ৳৫,০০০');
        $this->pay($party, '2026-12-01', '3000.50');
        $this->assertSame([4999, 0, null, 0, 0], $this->standing($company));
    }

    public function test_commission_off_what_is_owed_pays_the_oldest_purchase_and_can_be_undone(): void
    {
        $company = $this->company();
        $party = (string) $company->party_id;
        $feed = $this->goods();
        $old = $this->buy($party, $feed, '2026-11-01', '2', '3000');
        $new = $this->buy($party, $feed, '2026-12-01', '2', '3000');
        $this->clean($this->get(route('panel.company_dues.bonuses.create', $party)))->assertSee('৳১২,০০০');

        $key = (string) Str::uuid();
        $this->bonus($company, ['against' => '৭,৫০০.২৫', 'form_key' => $key, 'note' => 'নভেম্বরের কমিশন'])->assertSessionHasNoErrors()->assertRedirect(route('panel.company_dues.show', $party));
        $this->bonus($company, ['against' => '7500.25', 'form_key' => $key])->assertSessionHasNoErrors();
        $voucher = Voucher::query()->ofType('supplier_bonus')->sole();
        $this->assertSame([-750025, 449975, 750025], [$this->net('4993'), $this->owed($party), (int) $voucher->total_paisa]);
        $this->assertSame([$old->id => 0, $new->id => 449975], PurchaseDues::openDue(collect([$old, $new])));
        $this->standing($company);
        $this->assertSame(0, $this->net('1010'), 'No money moved.');

        // The purchase says what closed it, and the common pages open.
        $this->get(route('panel.purchases.show', $old))->assertOk()->assertSee($voucher->number);
        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee('কোম্পানির কমিশন ও বোনাস');
        $this->clean($this->get(route('panel.company_dues.show', $party)))->assertSee('নভেম্বরের কমিশন');

        // The pages of dues, of cash and the payment page say the same.
        $this->get(route('panel.dues.show', $party))->assertOk()->assertSee('৪,৪৯৯.৭৫')->assertSee($new->number)->assertDontSee($old->number);
        $this->get(route('panel.supplier_payments.create', ['party' => $party]))->assertOk()->assertSee('৪,৪৯৯.৭৫');
        $this->get(route('panel.cashbook.index'))->assertOk()->assertDontSee($voucher->number);

        // Not more than is owed, not more than was owed on that day.
        $this->bonus($company, ['against' => '4499.76'])->assertSessionHasErrors('against');
        $this->bonus($company, ['against' => '1', 'done_on' => '2026-10-31'])->assertSessionHasErrors('against');
        $this->bonus($company, ['against' => '', 'cash' => ''])->assertSessionHasErrors('against');
        $this->bonus($company, ['against' => '5', 'done_on' => '2026-12-23'])->assertSessionHasErrors('done_on');
        $this->bonus($company, ['against' => ['5'], 'done_on' => ['x']])->assertSessionHasErrors(['against', 'done_on']);

        // Undone on its own page: owed again, the purchases open again.
        $this->post(route('panel.company_dues.bonuses.undo', [$party, $voucher]), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post(route('panel.company_dues.bonuses.undo', [$party, $voucher]), ['reason' => 'কোম্পানি দেয়নি আসলে'])->assertSessionHasNoErrors();
        $this->assertSame([0, 1200000, []], [$this->net('4993'), $this->owed($party), Bonuses::of($this->business, $party)]);
        $this->assertSame([$old->id => 600000, $new->id => 600000], PurchaseDues::openDue(collect([$old, $new])));
        $this->assertSame([12000, 6000, '2026-12-31', 6000, 0], $this->standing($company));
        $this->post(route('panel.company_dues.bonuses.undo', [$party, $voucher]), ['reason' => 'আবার ফিরিয়ে নিতে চাই'])->assertNotFound();
    }

    public function test_the_rest_of_a_commission_comes_in_money_as_an_income(): void
    {
        $company = $this->company();
        $party = (string) $company->party_id;
        $this->buy($party, $this->goods(), '2026-12-01', '1', '3000');
        $this->bonus($company, ['against' => '3000', 'cash' => '1,250.50'])->assertSessionHasNoErrors();
        $this->assertSame([-425050, 125050, 0, 2], [$this->net('4993'), $this->net('1010'), $this->owed($party), CompanyBonus::query()->count()]);
        $rows = Companies::statement($this->business, $party);
        $this->assertSame([300000, 0, 0], array_column($rows, 'left'));
        $this->assertSame([300000, -300000, 0], array_column($rows, 'change'));
        $this->clean($this->get(route('panel.company_dues.show', $party)))->assertSee('৳১,২৫০.৫০');

        // Nothing is owed: only money, and it needs a place to go.
        $this->bonus($company, ['against' => '1'])->assertSessionHasErrors('against');
        $this->bonus($company, ['cash' => '100', 'account_id' => ''])->assertSessionHasErrors('account_id');

        // Put right on the page of incomes: the new entry takes its place.
        $income = Voucher::query()->ofType('income')->sole();
        $new = Vouchers::correct($income, 'অঙ্কটা ভুল ছিল আসলে', ['voucher_date' => '2026-12-22', 'party_id' => $party, 'discount_paisa' => 0], [['line_kind' => 'account', 'account_id' => $this->account('4993'), 'amount_paisa' => 100000, 'side' => 'credit'], ['line_kind' => 'payment', 'account_id' => $this->account('1010'), 'amount_paisa' => 100000, 'side' => 'debit']], (string) $this->user->id);
        $this->assertSame([(string) $new->id, 400000], [(string) collect(Bonuses::of($this->business, $party))->firstWhere('cash', true)['voucher']->id, collect(Bonuses::of($this->business, $party))->sum(fn ($r) => (int) $r['voucher']->total_paisa)]);
        // Undone on the page of the voucher: gone here too.
        Vouchers::reverse($new, 'এটাও ভুল করে লেখা', (string) $this->user->id);
        $this->assertCount(1, Bonuses::of($this->business, $party));
    }

    public function test_a_company_is_added_once_changed_and_taken_off_and_the_books_stay(): void
    {
        $this->clean($this->get(route('panel.company_dues.index')))->assertSee('এখনো কোনো কোম্পানি লেখা হয়নি');
        $this->clean($this->get(route('panel.company_dues.create')));
        $data = ['party_name' => 'সবুজ ভেট', 'pays_in_days' => '১৫', 'credit_limit' => '২,৫০,০০০', 'officer' => 'করিম', 'agreed' => 'মাস শেষে'];
        $this->post(route('panel.company_dues.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $company = CompanyTerm::query()->with('party')->sole();
        $party = (string) $company->party_id;
        $this->assertSame([15, 25000000, 'করিম', true], [$company->pays_in_days, $company->credit_limit_paisa, $company->officer, in_array('supplier', $company->party->roleKeys(), true)]);
        $this->post(route('panel.company_dues.store'), $data)->assertSessionHasErrors('party_id');
        $this->post(route('panel.company_dues.store'), ['pays_in_days' => '400'])->assertSessionHasErrors(['party_id', 'pays_in_days']);
        $this->clean($this->get(route('panel.company_dues.edit', $party)))->assertSee('করিম');
        $this->put(route('panel.company_dues.update', $party), ['pays_in_days' => '0', 'party_id' => 'x'])->assertSessionHasNoErrors();
        $this->assertSame([0, null, $party], [$company->fresh()->pays_in_days, $company->fresh()->credit_limit_paisa, (string) $company->fresh()->party_id]);

        $this->buy($party, $this->goods(), '2026-12-01', '1', '3000');
        $this->delete(route('panel.company_dues.destroy', $party))->assertRedirect(route('panel.company_dues.index'));
        $this->assertSame([0, 300000], [CompanyTerm::query()->count(), $this->owed($party)]);
        // Still owed, so the list offers to put it back.
        $this->clean($this->get(route('panel.company_dues.index')))->assertSee('সবুজ ভেট')->assertSee(route('panel.company_dues.create', ['party' => $party]));
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'commerce.feed_shop.company.%')->where('meta', 'like', '%করিম%')->count());
    }

    public function test_one_notice_a_day_without_a_name_or_a_sum(): void
    {
        $a = $this->company('সোনালী ফিড', 30);
        $b = $this->company('সবুজ ভেট', 15);
        $feed = $this->goods();
        $this->buy((string) $a->party_id, $feed, '2026-11-25', '1', '3000'); // 25 December
        $this->buy((string) $b->party_id, $feed, '2026-12-10', '1', '3000'); // 25 December
        $this->buy((string) $b->party_id, $feed, '2026-12-20', '1', '3000');
        $this->assertSame([1, 0], [CompanyNews::run(), CompanyNews::run()]);
        $news = Notification::query()->withoutGlobalScopes()->where('type', 'company.due')->where('channel', Notification::IN_APP)->sole();
        $this->assertStringContainsString('২টি কেনার', $news->body);
        $this->assertStringNotContainsString('ফিড', $news->title.$news->body);
        // The job missed a day: made up for the next day, and never twice.
        $this->assertSame(0, CompanyNews::run('2026-12-23'));
        $this->assertSame([1, 0], [CompanyNews::run('2027-01-02'), CompanyNews::run('2027-01-02')]);
        config(['hisabdali.company_dues.notice_on' => false]);
        $this->assertSame(0, CompanyNews::run('2027-01-01'));
    }

    public function test_who_may_see_and_write_and_another_shop(): void
    {
        $company = $this->company();
        $party = (string) $company->party_id;
        $this->buy($party, $this->goods(), '2026-12-01', '1', '3000');
        $this->only(['commerce.feed_shop.company.view']);
        $this->get(route('panel.company_dues.index'))->assertOk()->assertDontSee(route('panel.company_dues.create'));
        $this->get(route('panel.company_dues.show', $party))->assertOk()->assertDontSee(route('panel.company_dues.bonuses.create', $party));
        foreach ([['get', 'create', []], ['get', 'edit', $party], ['get', 'bonuses.create', $party], ['get', 'targets.create', $party], ['delete', 'destroy', $party], ['post', 'bonuses.store', $party]] as [$verb, $name, $of]) {
            $this->{$verb}(route('panel.company_dues.'.$name, $of))->assertForbidden();
        }
        // Who may write commission but no income writes only what comes off the dues.
        $this->only(['commerce.feed_shop.company.view', 'commerce.feed_shop.company.manage']);
        $this->clean($this->get(route('panel.company_dues.bonuses.create', $party)))->assertDontSee('name="cash"', false);
        $this->bonus($company, ['cash' => '500'])->assertSessionHasErrors('against');
        $this->bonus($company, ['against' => '500', 'cash' => '500'])->assertSessionHasNoErrors();
        $this->assertSame([0, 250000], [$this->net('1010'), $this->owed($party)]);
        $voucher = Voucher::query()->ofType('supplier_bonus')->sole();
        $this->post(route('panel.company_dues.bonuses.undo', [$party, $voucher]), ['reason' => 'ফিরিয়ে নিতে চাই আমি'])->assertSessionHas('error');
        $this->assertTrue($voucher->fresh()->isPosted());
        $this->only(['core.inventory.item.view']);
        $this->get(route('panel.company_dues.index'))->assertForbidden();

        [, $other] = $this->owner('feed');
        $this->shopOn($other);
        $this->get(route('panel.company_dues.index'))->assertOk()->assertDontSee('সোনালী ফিড');
        $this->get(route('panel.company_dues.show', $party))->assertNotFound();
        $this->post(route('panel.company_dues.bonuses.store', $party), ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'against' => '5'])->assertNotFound();
        $this->post(route('panel.company_dues.store'), ['party_id' => $party])->assertSessionHasErrors('party_id');
    }

    public function test_paper_excel_and_english(): void
    {
        $company = $this->company('Golden Feed');
        $party = (string) $company->party_id;
        $feed = $this->goods('Layer feed');
        $first = $this->buy($party, $feed, '2026-11-01', '2', '3000');
        PurchaseBook::purchase($this->business, ['voucher_date' => '2026-11-02', 'party_id' => $party, 'pay_mode' => 'full', 'payments' => [['account_id' => $this->account('1010')]], 'lines' => [['item_id' => $feed->item_id, 'unit_id' => $this->unit('bag'), 'qty' => '1', 'rate' => '3000']]], (string) $this->user->id);
        $this->giveBack($first, '2026-11-03', '1');
        Bonuses::write($this->business, $company, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-01', 'against_paisa' => 10000], (string) $this->user->id);
        $this->assertSame([2900, 2900, null, 0, 0], $this->standing($company));
        $this->assertSame([600000, 0, -300000, -10000], array_column(Companies::statement($this->business, $party), 'change'));

        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.company_dues.index', ['export' => $format]))->assertOk();
            $this->get(route('panel.company_dues.show', ['party' => $party, 'export' => $format]))->assertOk();
        }

        $this->withSession(['locale' => 'en']);

        foreach (['index', 'create'] as $page) {
            $this->english(route('panel.company_dues.'.$page));
        }
        foreach (['show', 'edit', 'targets.create', 'bonuses.create'] as $page) {
            $this->english(route('panel.company_dues.'.$page, $party));
        }
    }

    /** Batch 46: the same pages serve a pharmacy, but in a feed shop only its own key opens them. */
    public function test_the_key_of_a_pharmacy_opens_nothing_in_a_feed_shop(): void
    {
        $company = $this->company('সোনালী ফিড', 30);
        $show = route('panel.company_dues.show', $company->party_id);

        $this->only(['commerce.pharmacy.company.view', 'commerce.pharmacy.company.manage']);
        $this->get(route('panel.company_dues.index'))->assertForbidden();
        $this->get($show)->assertForbidden();
        $this->get(route('panel.company_dues.create'))->assertForbidden();

        $this->only(['commerce.feed_shop.company.view', 'commerce.pharmacy.company.manage']);
        $this->get($show)->assertOk()->assertDontSee(route('panel.company_dues.edit', $company->party_id), false);
        $this->get(route('panel.company_dues.edit', $company->party_id))->assertForbidden();
    }
}
