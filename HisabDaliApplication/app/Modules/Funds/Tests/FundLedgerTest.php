<?php

namespace App\Modules\Funds\Tests;

use App\Models\JournalLine;
use App\Models\Voucher;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\Funds;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M48.05 The fund as a dimension of the ledger: posting, taking back, correcting, two funds, never below zero. Added by hand (batch 30). */
class FundLedgerTest extends TestCase
{
    use FundSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFunds();
    }

    /** @param \Closure(): mixed $do */
    private function refused(string $why, \Closure $do, string $field = 'fund_id'): void
    {
        try {
            $do();
            $this->fail('Should have been refused: '.$why);
        } catch (VoucherException $e) {
            $this->assertSame($why, $e->codeKey);
            $this->assertSame($field, $e->field());
        }
    }

    public function test_every_line_of_a_voucher_carries_its_fund_and_two_funds_stay_apart(): void
    {
        [$zakat, $building] = [$this->fund(), $this->fund(Fund::BUILDING)];
        $gift = $this->came(5000, $zakat);
        $this->came(3000, $building, money: '1030');
        $this->came(1000);
        $this->paid(700, $building, '5160', money: '1030');

        $this->assertSame([(string) $zakat->getKey()], JournalLine::query()->where('entry_id', $gift->journal_entry_id)->pluck('fund_id')->unique()->values()->all());
        $this->assertSame([5000, 2300, 1000], [$this->has($zakat), $this->has($building), $this->has()]);
        // All funds together are the money accounts.
        $this->assertSame(Vouchers::balance($this->account('1010')) + Vouchers::balance($this->account('1030')), array_sum(Funds::moneys((string) $this->mosque->getKey())));
        // Up to a day.
        $this->assertSame(0, Funds::money((string) $this->mosque->getKey(), (string) $zakat->getKey(), '2026-12-09'));
    }

    public function test_a_bill_on_credit_touches_the_fund_only_when_it_is_paid(): void
    {
        $building = $this->fund(Fund::BUILDING);
        $this->came(1000, $building);
        $shop = $this->person('রড সিমেন্টের দোকান', null, ['supplier']);
        CategoryVouchers::record($this->mosque, 'expense', ['voucher_date' => '2026-12-12', 'party_id' => (string) $shop->getKey(), 'lines' => [['account_id' => $this->account('5160'), 'amount_paisa' => 900000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 40000]], 'fund_id' => (string) $building->getKey()], $this->mosqueUserId);

        $this->assertSame(600, $this->has($building));
    }

    public function test_a_fund_cannot_go_below_zero_but_the_general_one_can(): void
    {
        $zakat = $this->fund();
        $this->came(500, $zakat);
        $count = Voucher::query()->count();

        $this->refused('fund_short', fn () => $this->paid(501, $zakat, '5160'));
        $this->assertSame($count, Voucher::query()->count());
        $this->assertSame(500, $this->has($zakat));

        $this->paid(200);
        $this->assertSame(-200, $this->has());
        $this->paid(500, $zakat, '5160');
        $this->assertSame(0, $this->has($zakat));
    }

    public function test_taking_back_gives_the_money_to_the_same_fund_and_is_refused_when_it_was_spent(): void
    {
        $building = $this->fund(Fund::BUILDING);
        $gift = $this->came(1000, $building);
        $cost = $this->paid(800, $building, '5160');

        $this->refused('fund_short', fn () => Vouchers::reverse($gift, 'ভুল করে লেখা হয়েছিল', $this->mosqueUserId));
        $this->assertTrue($gift->refresh()->isPosted());
        $this->assertSame(200, $this->has($building));

        Vouchers::reverse($cost, 'ভুল করে লেখা হয়েছিল', $this->mosqueUserId);
        $this->assertSame([1000, 0], [$this->has($building), $this->has()]);
        Vouchers::reverse($gift->refresh(), 'ভুল করে লেখা হয়েছিল', $this->mosqueUserId);
        $this->assertSame([0, 0], [$this->has($building), $this->has()]);
    }

    public function test_a_corrected_voucher_keeps_its_fund_and_is_judged_at_the_end(): void
    {
        $building = $this->fund(Fund::BUILDING);
        $gift = $this->came(1000, $building);
        $this->paid(800, $building, '5160');
        $lines = fn (int $taka) => [['line_kind' => 'account', 'account_id' => $this->account('4020'), 'amount_paisa' => $taka * 100, 'side' => 'credit'], ['line_kind' => 'payment', 'account_id' => $this->account('1010'), 'amount_paisa' => $taka * 100, 'side' => 'debit']];

        // 1,000 was 900: the fund has 800 less for a moment, which is no reason to refuse.
        $new = Vouchers::correct($gift, 'আসলে ৯০০ টাকা ছিল', ['voucher_date' => '2026-12-10'], $lines(900), $this->mosqueUserId);
        $this->assertSame((string) $building->getKey(), $new->fund_id);
        $this->assertSame(100, $this->has($building));

        // 700 would leave it short: nothing of the correction stays.
        $this->refused('fund_short', fn () => Vouchers::correct($new, 'আসলে ৭০০ টাকা ছিল', ['voucher_date' => '2026-12-10'], $lines(700), $this->mosqueUserId));
        $this->assertTrue($new->refresh()->isPosted());
        // Out of the fund altogether: the same.
        $this->refused('fund_short', fn () => Vouchers::correct($new, 'সাধারণ ফান্ডের টাকা ছিল', ['voucher_date' => '2026-12-10', 'fund_id' => null], $lines(900), $this->mosqueUserId));
        $this->assertSame(100, $this->has($building));
    }

    public function test_only_a_fund_of_this_mosque_that_is_in_use_can_be_named(): void
    {
        $zakat = $this->fund();
        $gift = $this->came(100, $zakat);
        ['business' => $other] = $this->signInOwner('mosque');
        $foreign = FundBook::add($other, ['name' => 'যাকাত', 'kind' => 'zakat'], (string) auth()->id());
        $this->asMosqueOwner();

        $this->refused('fund', fn () => $this->came(100, $foreign));

        // A business that is no mosque has no funds at all.
        ['business' => $shop] = $this->signInOwner('grocery');
        $this->assertSame([], Funds::options($shop));
        $this->assertNull(Funds::forVoucher($shop, 'expense', []));
        $this->asMosqueOwner();
        $this->assertSame((string) $zakat->getKey(), $gift->fund_id);
    }
}
