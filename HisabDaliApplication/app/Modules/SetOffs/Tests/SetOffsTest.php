<?php

namespace App\Modules\SetOffs\Tests;

use App\Models\Voucher;
use App\Modules\Instalments\Support\InstalmentBook;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Loans\Support\LoanSchedule;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\PurchaseDues;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SetOffs\Support\SetOffException;
use App\Modules\SetOffs\Support\SetOffs;
use App\Modules\Zakat\Support\BusinessBooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M57.06, M13.05 Dues of one person set off against each other: dadon with a plan, purchases, taking back, refusals, pages. Added by hand (batch 35). */
class SetOffsTest extends TestCase
{
    use RefreshDatabase;
    use TradeSetup {
        setUp as farmSetUp;
    }

    private Party $trader;

    protected function farmType(): string
    {
        return 'poultry';
    }

    protected function setUp(): void
    {
        $this->farmSetUp();
        $this->trader = $this->party('করিম ফিড');
    }

    public function test_goods_first_then_the_oldest_dadon_and_the_plan_counts_it(): void
    {
        [$old, $new] = $this->all();
        $open = SetOffs::open($this->business, (string) $this->trader->id);
        $this->assertSame([5000000, 1500000, [1000000, 3000000]], [$open['owed'], $open['goods'], array_column($open['loans'], 'left')]);
        $give = SetOffs::proposal($open);
        $this->assertSame([1500000, [(string) $old->operation_id => 1000000, (string) $new->operation_id => 2500000], 5000000], [$give['goods'], $give['loans'], $give['total']]);
        $cash = $this->balance('1010');

        $voucher = $this->settle(['goods_paisa' => $give['goods'], 'loans' => $give['loans']]);
        $this->assertSame(['party_set_off', 5000000, $cash], [$voucher->voucher_type, $voucher->total_paisa, $this->balance('1010')]);
        $this->assertStringStartsWith('KT-', $voucher->number);
        $this->assertSame([0, 0, 500000], [PartyBalances::receivable((string) $this->business->id, (string) $this->trader->id), $this->balance('2010'), -$this->balance('2110')]);
        $this->assertSame([Loan::SETTLED, Loan::ACTIVE, 500000], [$old->fresh()->status, $new->fresh()->status, Loans::balance($new)]);

        // The instalments: ten of ৳3,000; 25,000 pays eight and a part of the ninth.
        $this->assertSame(2500000, Loans::paidTowardPlan($new));
        $this->assertSame(['paid', 'part'], [LoanSchedule::instalments($new->fresh())[7]['state'], LoanSchedule::instalments($new->fresh())[8]['state']]);
        $this->assertSame(500000, array_sum(array_column(array_filter(InstalmentBook::open('2026-12-22'), fn ($i) => $i['kind'] === 'taken'), 'left')));
        $this->assertCount(2, Loans::statement($new));

        // The purchase is paid by it, and the lists of dues agree.
        $this->assertCount(0, PurchaseDues::openPurchases((string) $this->business->id, (string) $this->trader->id));
        $this->assertSame([-500000], array_column(DuesBook::forParty((string) $this->business->id, (string) $this->trader->id, '2026-12-22'), 'net'));

        foreach ([route('panel.loans.show', $new), route('panel.loans.show', $old), route('panel.parties.show', $this->trader), route('panel.vouchers.show', $voucher), route('panel.set_offs.show', $voucher), route('panel.instalments.index'), route('panel.vouchers.index')] as $url) {
            $this->get($url)->assertOk();
        }

        // Taken back from the general page of vouchers: both dadon stand open again.
        $this->post(route('panel.vouchers.reverse', $voucher), ['reason' => 'ভুল হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame([Voucher::REVERSED, Loan::ACTIVE, 1000000, 3000000, 0], [$voucher->fresh()->status, $old->fresh()->status, Loans::balance($old), Loans::balance($new), Loans::paidTowardPlan($new)]);
        $this->assertSame(['upcoming'], array_values(array_unique(array_diff(array_column(LoanSchedule::instalments($new->fresh()), 'state'), ['due_soon', 'overdue']))));
        $this->assertCount(1, PurchaseDues::openPurchases((string) $this->business->id, (string) $this->trader->id));
        $this->assertEquals($open, SetOffs::open($this->business, (string) $this->trader->id));
    }

    public function test_no_side_goes_below_zero_neither_then_nor_now(): void
    {
        [$old] = $this->all();
        $op = (string) $old->operation_id;
        $this->assertSame('nothing', $this->no(['goods_paisa' => 0, 'loans' => [$op => 0]]));
        $this->assertSame('over_owed', $this->no(['goods_paisa' => 5000001]));
        $this->assertSame('over_goods', $this->no(['goods_paisa' => 1500001]));
        $this->assertSame('over_loan', $this->no(['loans' => [$op => 1000001]]));
        $this->assertSame('loan', $this->no(['loans' => [(string) Str::uuid() => 1]]));
        // On the 15th nothing was owed for birds yet.
        $this->assertSame('over_owed', $this->no(['goods_paisa' => 100, 'done_on' => '2026-12-15']));
        $other = $this->party('অন্য লোক');
        $this->assertSame('over_owed', $this->no(['goods_paisa' => 100], $other));
        // Somebody else's dadon.
        $this->trade('sale', $this->hens(10, ['name' => 'আরেক শেড']), ['heads' => 5, 'amount_paisa' => 100000], ['pay' => 'due', 'party_id' => (string) $other->id]);
        $this->assertSame('loan', $this->no(['loans' => [$op => 100]], $other));

        // What was paid later counts: he paid all on the 22nd, so nothing is left to set off on the 21st.
        $key = (string) Str::uuid();
        $first = $this->settle(['goods_paisa' => 1500000, 'form_key' => $key]);
        $this->assertSame((string) $first->id, (string) $this->settle(['goods_paisa' => 1500000, 'form_key' => $key])->id);
        $this->assertSame('over_goods', $this->no(['goods_paisa' => 1, 'done_on' => '2026-12-21']));
        $this->assertSame(1, Voucher::query()->ofType(SetOffs::TYPE)->count());
        // The dadon cannot lose its first voucher while a setting off stands on it.
        $this->settle(['loans' => [$op => 100]]);
        $this->assertCount(1, Loans::laterVoucherIds($old));
    }

    public function test_the_form_the_paper_and_taking_back(): void
    {
        [$old, $new] = $this->all();
        $this->get(route('panel.loans.show', $old))->assertOk()->assertSee(route('panel.set_offs.create', ['party' => $this->trader->id]), false);
        $this->get(route('panel.set_offs.create', ['party' => $this->trader->id]))->assertOk()->assertSee('৳৫০,০০০.০০')->assertSee('value="১৫০০০', false);
        $this->get(route('panel.set_offs.create', ['party' => 'x']))->assertNotFound();
        $this->get(route('panel.set_offs.create', ['party' => $this->party('খালি')->id]))->assertOk()->assertSee('পাওনা নেই')->assertDontSee('name="goods"', false);

        $post = fn (array $data) => $this->post(route('panel.set_offs.store'), $data + ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->trader->id, 'done_on' => '2026-12-22']);
        $post(['goods' => '৯৯,৯৯৯'])->assertSessionHasErrors('goods');
        $post(['loans' => [(string) $old->operation_id => '১০,০০১']])->assertSessionHasErrors('loans.'.$old->operation_id);
        $post(['goods' => 'abc'])->assertSessionHasErrors('goods');
        $post(['goods' => '5', 'loans' => 'x'])->assertSessionHasErrors('loans');
        $post(['goods' => '১৫,০০০', 'loans' => [(string) $old->operation_id => '৫,০০০.৫০', (string) $new->operation_id => ''], 'note' => 'ব্যাচ শেষে হিসাব'])->assertSessionHasNoErrors();
        $voucher = Voucher::query()->ofType(SetOffs::TYPE)->sole();
        $this->assertSame([2000050, 499950], [$voucher->total_paisa, Loans::balance($old)]);
        $this->get(route('panel.set_offs.show', $voucher))->assertOk()->assertSee('৳২০,০০০.৫০')->assertSee('৳২৯,৯৯৯.৫০')->assertSee('ব্যাচ শেষে হিসাব');

        $this->user->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        foreach ([route('panel.set_offs.create', ['party' => $this->trader->id]), route('panel.set_offs.show', $voucher), route('panel.loans.show', $new)] as $url) {
            $this->assertDoesNotMatchRegularExpression('/set_offs\.[a-z_]+/', preg_replace('#(route|href|action|src|name)="[^"]*"#', '', $this->get($url)->assertOk()->getContent()));
        }

        $this->post(route('panel.set_offs.undo', $voucher), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.set_offs.undo', $voucher), ['reason' => 'ভুল মানুষ ছিল'])->assertSessionHasNoErrors();
        $this->assertSame([Voucher::REVERSED, 1000000], [$voucher->fresh()->status, Loans::balance($old)]);
        $this->get(route('panel.set_offs.show', $voucher))->assertOk()->assertDontSee(route('panel.set_offs.undo', $voucher), false);
        $sale = Voucher::query()->ofType('livestock_sale')->first();
        $this->get(route('panel.set_offs.show', $sale))->assertNotFound();
    }

    public function test_only_who_may_write_loans_and_only_the_own_business(): void
    {
        $this->all();
        $voucher = $this->settle(['goods_paisa' => 100]);
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.set_offs.create', ['party' => $this->trader->id]))->assertForbidden();
        $this->post(route('panel.set_offs.undo', $voucher), ['reason' => 'চেষ্টা করলাম'])->assertForbidden();
        $this->owner('poultry');
        $this->freshAccess();
        $this->get(route('panel.set_offs.create', ['party' => $this->trader->id]))->assertNotFound();
        $this->get(route('panel.set_offs.show', $voucher))->assertNotFound();
        $this->post(route('panel.set_offs.store'), ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->trader->id, 'done_on' => '2026-12-22', 'goods' => '1'])->assertSessionHasErrors('party_id');
    }

    public function test_a_sale_on_credit_is_closed_and_cash_and_zakat_stay_right(): void
    {
        // A trader gave a dadon and took goods on credit: the memo is paid by it, in any business.
        $party = (string) $this->trader->id;
        $by = (string) $this->user->id;
        $loan = Loans::create($this->business, ['loan_kind' => 'dadan_taken', 'party_id' => $party, 'started_on' => '2026-12-03', 'amount_paisa' => 2000000, 'account_id' => $this->account('1010')], $by);
        $item = $this->feed('ভুট্টা', '100', '30');
        [$sale] = array_values(array_filter(SalesService::createSale($this->business, ['voucher_date' => '2026-12-10', 'party_id' => $party, 'items' => [['item_id' => $item->id, 'stock_location_id' => $this->store(), 'qty' => '50', 'unit_id' => $item->base_unit_id, 'rate' => '100', 'discount_type' => 'amount', 'discount_value' => '']], 'payments' => []], $by), fn ($v) => $v instanceof Voucher));
        $this->assertSame(500000, SalesBook::openOn($sale));
        $choices = ['stock' => 'cost', 'dues' => 'all', 'debts' => 'all'];
        $worth = fn () => collect(BusinessBooks::lines($this->business, '2026-12-22', $choices))->map(fn (array $l) => json_encode($l))->implode('|');
        $cashbook = fn () => preg_replace('/\s+/', ' ', strip_tags($this->get(route('panel.cashbook.index', ['account' => $this->account('1010'), 'date' => '2026-12-22']))->assertOk()->getContent()));
        [$before, $cash] = [$worth(), $this->balance('1010')];
        $voucher = $this->settle(['loans' => [(string) $loan->operation_id => 500000]]);
        $this->assertSame([0, $cash, 1500000], [SalesBook::openOn($sale), $this->balance('1010'), Loans::balance($loan)]);
        $this->assertStringNotContainsString('কাটাকাটি', $cashbook());
        $this->assertStringContainsString('1500000', $worth());
        $this->assertNotSame($before, $worth());
        SetOffs::undo($voucher, 'ভুল লেখা হয়েছিল', $by);
        $this->assertSame([500000, $before], [SalesBook::openOn($sale), $worth()]);
    }

    public function test_a_dadon_is_not_set_off_on_a_day_before_it_was_taken(): void
    {
        $party = (string) $this->trader->id;
        // The birds were sold before, and nothing changed since: the two sides stand the same on both days.
        $this->trade('sale', $this->hens(500), ['heads' => 100, 'amount_paisa' => 2000000], ['pay' => 'due', 'party_id' => $party, 'done_on' => '2026-12-05']);
        $loan = Loans::create($this->business, ['loan_kind' => 'dadan_taken', 'party_id' => $party, 'started_on' => '2026-12-15', 'amount_paisa' => 1000000, 'account_id' => $this->account('1010')], (string) $this->user->id);
        $op = (string) $loan->operation_id;
        $this->assertSame('loan', $this->no(['loans' => [$op => 100], 'done_on' => '2026-12-10']));
        $this->settle(['loans' => [$op => 1000000], 'done_on' => '2026-12-15']);
        $this->assertSame([0, 0, 1000000], [Loans::balance($loan, '2026-12-14'), Loans::balance($loan), $this->balance('1100')]);
    }

    public function test_the_purchase_says_what_closed_it_and_can_still_be_taken_back(): void
    {
        $this->all();
        $voucher = $this->settle(['goods_paisa' => 1500000]);
        $purchase = Voucher::query()->ofType('purchase')->sole();
        $this->get(route('panel.purchases.show', $purchase))->assertOk()->assertSee($voucher->number)->assertSee(route('panel.set_offs.show', $voucher), false);
        // Birds that came back: what was set off stands as money he has with us, on both sides of the books.
        $trade = \App\Modules\LivestockBooks\Models\LivestockTrade::query()->sole();
        \App\Modules\LivestockBooks\Support\Trades::undo($trade, 'মুরগি ফেরত এসেছে', (string) $this->user->id);
        $this->assertSame([-1500000, 0], [$this->balance('1100'), $this->balance('2010')]);
        $this->assertSame([0, 0], [SetOffs::open($this->business, (string) $this->trader->id)['owed'], SetOffs::open($this->business, (string) $this->trader->id)['goods']]);
        SetOffs::undo($voucher, 'মুরগি ফেরত এসেছে', (string) $this->user->id);
        $this->assertSame([0, -1500000], [$this->balance('1100'), $this->balance('2010')]);
    }

    /** Goods ৳15,000 on credit, two dadon (the second with ten instalments), birds for ৳50,000 on credit. @return array{0: Loan, 1: Loan} */
    private function all(): array
    {
        $by = (string) $this->user->id;
        $party = (string) $this->trader->id;
        PurchaseBook::purchase($this->business, ['voucher_date' => '2026-12-02', 'party_id' => $party, 'lines' => [['item_id' => $this->feed('ফিড', '1')->id, 'unit_id' => \App\Models\Unit::query()->where('key', 'kg')->value('id'), 'qty' => '300', 'rate' => '50']], 'pay_mode' => 'none'], $by);
        $loan = fn (int $paisa, string $day, array $more = []) => Loans::create($this->business, $more + ['loan_kind' => 'dadan_taken', 'party_id' => $party, 'started_on' => $day, 'amount_paisa' => $paisa, 'account_id' => $this->account('1010')], $by);
        $old = $loan(1000000, '2026-12-03');
        $new = $loan(3000000, '2026-12-04', ['plan' => ['freq' => 'monthly', 'instalment_paisa' => 300000, 'first_due_on' => '2027-01-10', 'count' => 10, 'remind_before_days' => 1]]);
        $this->trade('sale', $this->hens(500), ['heads' => 250, 'amount_paisa' => 5000000], ['pay' => 'due', 'party_id' => $party, 'done_on' => '2026-12-20']);

        return [$old, $new];
    }

    /** @param array<string, mixed> $data */
    private function settle(array $data, ?Party $with = null): Voucher
    {
        return SetOffs::write($this->business, (string) ($with ?? $this->trader)->id, $data + ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22'], (string) $this->user->id);
    }

    /** @param array<string, mixed> $data */
    private function no(array $data, ?Party $with = null): ?string
    {
        try {
            $this->settle($data, $with);
        } catch (SetOffException $e) {
            $this->assertStringNotContainsString('set_offs.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }
}
