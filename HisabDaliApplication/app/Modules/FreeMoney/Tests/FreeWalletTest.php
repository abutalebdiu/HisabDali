<?php

namespace App\Modules\FreeMoney\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeInvoices\Support\Receipts;
use App\Modules\FreeMoney\Database\Seeders\FreeMoneyDemo;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeMoney\Models\FreeWalletMove;
use App\Modules\FreeMoney\Support\Fees;
use App\Modules\FreeMoney\Support\Rates;
use App\Modules\FreeMoney\Support\Remittances;
use App\Modules\FreeMoney\Support\WalletBook;
use App\Modules\FreeMoney\Support\Wallets;
use App\Modules\FreeMoney\Support\Withdrawals;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47.03 Wallets, withdrawals and fees in the books. Added by hand (batch 29). */
class FreeWalletTest extends TestCase
{
    use MoneySetup;
    use RefreshDatabase;

    public function test_an_opening_stands_against_the_opening_account_and_only_once(): void
    {
        $wallet = $this->wallet('Upwork', 100050, '121.5');
        $this->assertStands([100050, 12156075], $wallet);
        $this->assertSame(-12156075, $this->freeBalance('3030'));
        $this->refused('opening_twice', fn () => WalletBook::opening($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 5, 'rate' => '1', 'day' => '2026-12-01'], $this->freeUserId));
        $this->refused('same_name', fn () => $this->wallet('upwork'));
        $this->refused('rate', fn () => $this->wallet('Fiverr', 100, ''));
        $this->assertSame(1, FreeWallet::query()->count(), 'a refused opening leaves no wallet');
        $this->wallet('Upwork', null, '', ['currency' => 'EUR']);
    }

    public function test_money_arrives_with_fee_tax_and_a_gain(): void
    {
        $wallet = $this->wallet('Upwork', 100000, '120');
        // $500 left, $2 of it a fee; the bank gave 122 for 498, took ৳100 as fee and ৳1,000 as tax.
        $row = $this->take($wallet, 50000, ['got' => 6075600 - 10000 - 100000, 'fee' => 10000, 'tax' => 100000, 'certificate_no' => 'C-1'], ['fee_minor' => 200]);
        $this->assertStands([50000, 6000000], $wallet);
        $this->assertSame(5965600, $this->freeAccountBalance($this->freeBank));
        $this->assertSame(24000 + 10000, $this->freeBalance('5999'));
        $this->assertSame(100000, $this->freeBalance('1185'));
        // 498 at 122 instead of 120.
        $this->assertSame(-99600, $this->freeBalance('4963'));
        $this->assertSame('122', Withdrawals::rate($row));
        $this->assertSame('2026-12-22', $row->voucher->voucher_date->toDateString());

        $this->assertSame([['2026-12-22', 'Upwork', 'USD', 49800, '122', 5965600, 100000, 'C-1', false]], Remittances::rows($this->agency, '2026-07-01', '2027-06-30')->map(fn (array $r) => [$r['day'], $r['from'], $r['currency'], $r['minor'], $r['rate'], $r['paisa'], $r['tax_paisa'], $r['certificate_no'], $r['paper']])->all());
        $this->assertCount(0, Remittances::rows($this->agency, '2026-12-23', '2027-06-30'));
        Withdrawals::papers($row, ['paper_on' => '2026-12-23']);
        $this->assertTrue(Remittances::rows($this->agency, '2026-07-01', '2027-06-30')[0]['paper']);
        // Sums and tax are nobody's business in the change log.
        $this->assertStringNotContainsString('59,656', AuditLog::query()->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_odd_rates_in_parts_end_at_nothing_in_both(): void
    {
        $wallet = $this->wallet('Fiverr', 33333, '117.3333');
        $this->more($wallet, 101, '123.4567');
        $this->more($wallet, 7, '119.9999');
        foreach ([1, 3333, 9999] as $part) {
            $this->take($wallet, $part, ['got' => $part * 118, 'came_on' => '2026-12-23']);
            $this->assertWallets();
        }
        WalletBook::fee($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 77, 'day' => '2026-12-23'], $this->freeUserId);
        $rest = Wallets::balance($wallet)['minor'];
        $this->take($wallet, $rest, ['got' => $rest * 110, 'came_on' => '2026-12-23'], ['left_on' => '2026-12-23']);
        $this->assertStands([0, 0], $wallet);
        $this->assertGreaterThan(0, $this->freeBalance('5997'));
    }

    public function test_a_form_sent_twice_does_it_once(): void
    {
        $wallet = $this->wallet('Upwork', 10000);
        $key = (string) Str::uuid();
        $first = $this->take($wallet, 9000, ['got' => 1080000], ['form_key' => $key]);
        $this->assertTrue($first->is($this->take($wallet, 9000, ['got' => 1080000], ['form_key' => $key])));
        $fee = ['form_key' => (string) Str::uuid(), 'minor' => 900, 'day' => '2026-12-23', 'words' => 'connects'];
        $voucher = WalletBook::fee($wallet, $fee, $this->freeUserId);
        $this->assertTrue($voucher->is(WalletBook::fee($wallet, $fee, $this->freeUserId)));
        $this->assertStands([100, 12000], $wallet);
        $this->assertSame(1, FreeWalletMove::query()->where('voucher_id', $voucher->getKey())->count());
    }

    public function test_money_on_the_way_cannot_be_used_and_arrives_later(): void
    {
        $wallet = $this->wallet('Upwork', 10000);
        $row = $this->take($wallet, 6000, null);
        $this->assertNull($row->voucher_id);
        $this->assertStands([10000, 1200000], $wallet);
        $this->assertSame(4000, Wallets::available($wallet, '2026-12-23'));
        $this->refused('below_zero', fn () => $this->take($wallet, 4001, null));
        $this->refused('below_zero', fn () => WalletBook::fee($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 4001, 'day' => '2026-12-23'], $this->freeUserId));
        $this->refused('before_left', fn () => Withdrawals::arrive($row, ['came_on' => '2026-12-19', 'got' => 720000], $this->freeUserId));
        $this->refused('far_off', fn () => Withdrawals::arrive($row, ['came_on' => '2026-12-22', 'got' => 6000], $this->freeUserId));
        Withdrawals::arrive($row, ['came_on' => '2026-12-22', 'got' => 714000, 'fee_minor' => 100], $this->freeUserId);
        // Pressed twice: once.
        Withdrawals::arrive($row, ['came_on' => '2026-12-22', 'got' => 714000], $this->freeUserId);
        $this->assertStands([4000, 480000], $wallet);
        $this->assertSame(12000, $this->freeBalance('5999'));
        $this->assertSame(-6000, $this->freeBalance('4963'), '$59 stood at 7,080 and brought 7,140');

        $again = $this->take($wallet, 4000, null);
        Withdrawals::cancel($again, 'did not go');
        $this->refused('not_on_way', fn () => Withdrawals::arrive($again, ['came_on' => '2026-12-22', 'got' => 480000], $this->freeUserId));
        $this->assertSame(4000, Wallets::available($wallet, '2026-12-23'));
    }

    public function test_to_another_wallet_nothing_is_gained_or_lost(): void
    {
        $upwork = $this->wallet('Upwork', 10000, '121');
        $payoneer = $this->wallet('Payoneer', null, '', ['kind' => 'payment']);
        $euro = $this->wallet('Wise', null, '', ['currency' => 'EUR']);
        $to = ['account_id' => null, 'to_wallet_id' => (string) $payoneer->getKey(), 'fee_minor' => 200];
        $row = $this->take($upwork, 10000, [], $to);
        $this->assertStands([0, 0], $upwork);
        $this->assertStands([9800, 1185800], $payoneer);
        $this->assertSame(24200, $this->freeBalance('5999'));
        $this->assertSame([0, 0], [$this->freeBalance('4963'), $this->freeBalance('5997')]);
        $this->assertCount(0, Remittances::rows($this->agency, '2026-07-01', '2027-06-30'), 'not in the bank yet');
        $this->refused('other_currency', fn () => $this->take($payoneer, 1000, [], ['to_wallet_id' => (string) $euro->getKey(), 'left_on' => '2026-12-22'] + $to));
        $this->refused('to', fn () => $this->take($payoneer, 1000, [], ['to_wallet_id' => (string) $payoneer->getKey(), 'left_on' => '2026-12-22'] + $to));

        // Taken on from there: the transfer can only be undone after that.
        $bank = $this->take($payoneer, 9000, ['got' => 1089000, 'came_on' => '2026-12-23'], ['left_on' => '2026-12-22']);
        $this->refused('later_needs', fn () => Vouchers::reverse($row->voucher, 'written by mistake', $this->freeUserId));
        $this->assertStands([800, 96800], $payoneer);
        Vouchers::reverse($bank->voucher, 'written by mistake', $this->freeUserId);
        Vouchers::reverse($row->voucher->refresh(), 'written by mistake', $this->freeUserId);
        $this->assertStands([10000, 1210000], $upwork);
        $this->assertSame(['cancelled', 'cancelled'], [$row->refresh()->state, $bank->refresh()->state]);
        $this->assertSame([0, 0], [$this->freeBalance('5999'), $this->freeAccountBalance($this->freeBank)]);
    }

    public function test_fees_things_bought_and_a_count(): void
    {
        $wallet = $this->wallet('Upwork', 10000, '120');
        WalletBook::fee($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 600, 'day' => '2026-12-21', 'project_id' => (string) $this->website->getKey(), 'words' => 'connects'], $this->freeUserId);
        $this->assertSame(72000, $this->freeBalance('5998', $this->website));
        $bought = WalletBook::buy($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 1400, 'day' => '2026-12-21', 'words' => 'hosting'], $this->freeUserId);
        $this->assertSame(168000, $this->freeBalance('5977'));
        $this->assertNull(WalletBook::count($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 8000, 'words' => 'same'], $this->freeUserId));
        WalletBook::count($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 7900, 'words' => 'less'], $this->freeUserId);
        $this->assertSame(12000, $this->freeBalance('5997'));
        WalletBook::count($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 7950, 'words' => 'more'], $this->freeUserId);
        $this->assertSame(-6000, $this->freeBalance('4963'));
        $this->assertStands([7950, 954000], $wallet);
        Vouchers::reverse($bought, 'written by mistake', $this->freeUserId);
        $this->assertStands([9350, 1122000], $wallet);

        $this->refused('project', fn () => WalletBook::fee($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 1, 'day' => '2026-12-21', 'project_id' => (string) Str::uuid()], $this->freeUserId));
        $this->refused('heading', fn () => WalletBook::buy($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 1, 'day' => '2026-12-21', 'account_id' => $this->freeBank], $this->freeUserId));
        $this->refused('not_empty', fn () => WalletBook::setActive($wallet, false));
        $this->take($wallet, 9350, ['got' => 1122000, 'came_on' => '2026-12-23']);
        $this->assertFalse(WalletBook::setActive($wallet, false)->active);
        $this->assertSame([], Wallets::options($this->agency));
        $this->refused('closed', fn () => $this->take($wallet, 1, null));
    }

    public function test_an_earlier_day_never_leaves_a_later_one_below_nothing(): void
    {
        $wallet = $this->wallet('Upwork', 10000, '200');
        $this->more($wallet, 10000, '100');
        $this->take($wallet, 10000, ['got' => 1500000, 'came_on' => '2026-12-23']);
        // All of it on a day on which it stood at 200: then more taka would have left than there was. Said in words.
        $this->refused('later_first', fn () => $this->take($wallet, 10000, ['got' => 1500000, 'came_on' => '2026-12-21']));
        $this->take($wallet, 5000, ['got' => 900000, 'came_on' => '2026-12-21']);
        $this->assertStands([5000, 500000], $wallet);
        $this->take($wallet, 5000, ['got' => 600000, 'came_on' => '2026-12-23']);
        $this->assertStands([0, 0], $wallet);
        $this->refused('below_zero', fn () => WalletBook::fee($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 1, 'day' => '2026-12-02'], $this->freeUserId));
        $opening = Voucher::query()->where('voucher_type', 'free_wallet')->orderBy('voucher_date')->first();
        $this->refused('later_needs', fn () => Vouchers::reverse($opening, 'written by mistake', $this->freeUserId));
        $this->assertWallets();
    }

    public function test_a_wallet_in_taka_needs_no_rate(): void
    {
        $wallet = $this->wallet('স্থানীয় সাইট', 500000, '', ['currency' => 'BDT']);
        $this->assertStands([500000, 500000], $wallet);
        $this->take($wallet, 500000, ['got' => 495000, 'fee' => 5000]);
        $this->assertStands([0, 0], $wallet);
        $this->assertSame([0, 0], [$this->freeBalance('4963'), $this->freeBalance('5997')]);
        $this->assertCount(0, Remittances::rows($this->agency, '2026-07-01', '2027-06-30'), 'not foreign');
    }

    public function test_the_table_of_fees_is_the_ledger(): void
    {
        $wallet = $this->wallet('Upwork', 100000, '120');
        WalletBook::fee($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 1000, 'day' => '2026-12-05', 'project_id' => (string) $this->website->getKey()], $this->freeUserId);
        $back = WalletBook::fee($wallet, ['form_key' => (string) Str::uuid(), 'minor' => 500, 'day' => '2026-12-05'], $this->freeUserId);
        Vouchers::reverse($back, 'written by mistake', $this->freeUserId);
        $this->take($wallet, 50000, ['got' => 5900000, 'fee' => 40000], ['fee_minor' => 100]);
        foreach (Fees::BY as $by) {
            $table = Fees::table($this->agency, '2026-07-01', '2027-06-30', $by);
            $this->assertSame([$this->freeBalance('5998'), $this->freeBalance('5999')], [$table['total']['market'], $table['total']['move']], $by);
        }
        $rows = collect(Fees::table($this->agency, '2026-07-01', '2027-06-30', 'project')['rows']);
        $this->assertSame([120000, 0], [$rows->firstWhere('key', (string) $this->website->getKey())['market'], $rows->firstWhere('key', (string) $this->website->getKey())['move']]);
        $this->assertNull(Fees::percent(5, 0));
        $this->assertSame('12.5', Fees::percent(125, 1000));
        $this->assertSame('10', Fees::percent(100, 1000));
    }

    /** Together with M47.02. */
    public function test_what_a_client_paid_through_a_wallet_is_in_the_fees_and_needs_the_later_ones_undone_first(): void
    {
        $wallet = $this->wallet('Upwork');
        $invoice = Invoices::issue(Invoices::draft($this->agency, ['party_id' => (string) $this->bright->getKey(), 'project_id' => (string) $this->website->getKey(), 'currency' => 'USD', 'lines' => [['words' => 'Work', 'qty' => '1', 'price_minor' => 40000]]], $this->freeUserId), ['day' => '2026-12-16', 'rate' => '120'], $this->freeUserId);
        $paid = Receipts::pay($this->agency, $this->bright, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-18', 'currency' => 'USD', 'minor' => 40000, 'fee_minor' => 4000, 'wallet_id' => (string) $wallet->getKey(), 'rate' => '122', 'invoice_ids' => [(string) $invoice->getKey()]], $this->freeUserId);
        $this->assertStands([36000, 4392000], $wallet);
        $bank = $this->take($wallet, 36000, ['got' => 4400000]);
        $this->assertStands([0, 0], $wallet);
        foreach (['wallet' => (string) $wallet->getKey(), 'month' => '2026-12', 'project' => (string) $this->website->getKey()] as $by => $key) {
            $row = collect(Fees::table($this->agency, '2026-07-01', '2027-06-30', $by)['rows'])->firstWhere('key', $key);
            // $400 at 122, $40 of it kept.
            $this->assertSame([4880000, 488000, '10'], [$row['gross'], $row['market'], $row['percent']], $by);
        }
        $this->refused('later_needs', fn () => Vouchers::reverse($paid->voucher, 'written by mistake', $this->freeUserId));
        Vouchers::reverse($bank->voucher, 'written by mistake', $this->freeUserId);
        Vouchers::reverse($paid->voucher->refresh(), 'written by mistake', $this->freeUserId);
        $this->assertStands([0, 0], $wallet);

        // Straight to the bank: foreign money that came, once.
        Receipts::pay($this->agency, $this->bright, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-19', 'currency' => 'USD', 'minor' => 40000, 'transfer_minor' => 1000, 'account_id' => $this->freeBank, 'got_paisa' => 4600000, 'tax_paisa' => 80000, 'invoice_ids' => [(string) $invoice->getKey()], 'certificate_no' => 'EC-7', 'certificate_got' => true], $this->freeUserId);
        $rows = Remittances::rows($this->agency, '2026-07-01', '2027-06-30');
        $this->assertSame([['client', 'Bright Pixel LLC', 39000, '120', 4600000, 80000, 'EC-7', true]], $rows->map(fn (array $r) => [$r['kind'], $r['from'], $r['minor'], $r['rate'], $r['paisa'], $r['tax_paisa'], $r['certificate_no'], $r['paper']])->all());
        $this->assertSame('receipt', Rates::last($this->agency, 'USD')['from']);
    }

    public function test_the_demo_fills_once_and_agrees(): void
    {
        FreeMoneyDemo::fill($this->agency->fresh());
        FreeMoneyDemo::fill($this->agency->fresh());
        $this->assertSame(2, FreeWallet::query()->count());
        $this->assertWallets();
    }

    public function test_rates_are_typed_and_the_last_one_is_proposed(): void
    {
        $this->assertNull(Rates::last($this->agency, 'USD'));
        Rates::note($this->agency, 'USD', '2026-12-10', '121.5', 'ব্যাংক', $this->freeUserId);
        Rates::note($this->agency, 'USD', '2026-12-10', '121.75', 'ব্যাংক', $this->freeUserId);
        Rates::note($this->agency, 'EUR', '2026-12-11', '130', null, $this->freeUserId);
        $last = Rates::last($this->agency, 'USD');
        $this->assertSame(['121.75', '2026-12-10', 'typed'], [$last['rate'], $last['day'], $last['from']]);
        $this->take($this->wallet('Upwork', 10000), 1000, ['got' => 123000]);
        $this->assertSame(['withdrawal', '123'], [Rates::last($this->agency, 'USD')['from'], Rates::last($this->agency, 'USD')['rate']]);
        $this->assertSame('130', Rates::last($this->agency, 'EUR')['rate']);
        $this->refused('currency', fn () => Rates::note($this->agency, 'BDT', '2026-12-10', '1', null, $this->freeUserId));
    }
}
