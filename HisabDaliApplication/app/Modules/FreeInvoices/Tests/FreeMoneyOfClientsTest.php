<?php

namespace App\Modules\FreeInvoices\Tests;

use App\Modules\FreeInvoices\Database\Seeders\FreeInvoiceDemo;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeReceipt;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeInvoices\Support\Receipts;
use App\Modules\FreeMoney\Support\Wallets;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\FreeProjects\Support\Milestones;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47.02 Invoices and the clients' money in the books: rates, parts, fees, tax, advances, taking back. Added by hand (batch 29). */
class FreeMoneyOfClientsTest extends TestCase
{
    use InvoiceSetup, RefreshDatabase;

    public function test_an_invoice_goes_into_the_books_at_the_rate_of_the_day(): void
    {
        $invoice = $this->freeInvoice($this->bright, 400_00, $this->website, rate: '121.75');

        $this->assertStringStartsWith('FV-', (string) $invoice->number());
        $this->assertSame(48_700_00, $invoice->total_paisa);
        $this->assertSame('2026-12-31', $invoice->due_on->toDateString());
        $this->assertSame(48_700_00, $this->freeBalance('1100', $this->website, (string) $this->bright->getKey()));
        $this->assertSame(-48_700_00, $this->freeBalance('4962', $this->website));
        $this->assertSame(['invoiced' => 48_700_00, 'received' => 0, 'due' => 48_700_00, 'advance' => 0], Invoices::figures($this->website));
        $this->assertFreeBooks();

        // The same press again changes nothing; an issued one is not written anew.
        $this->assertSame($invoice->voucher_id, Invoices::issue($invoice, ['day' => '2026-12-17', 'rate' => '100'], $this->freeUserId)->voucher_id);
        $this->assertFreeRefused('not_draft', fn () => Invoices::change($invoice, ['currency' => 'USD', 'lines' => [['words' => 'x', 'price_minor' => 1]]], $this->freeUserId));
        $this->assertFreeRefused('rate', fn () => Invoices::issue($this->freeDraft($this->bright, 100), ['day' => '2026-12-16'], $this->freeUserId));
        $this->assertFreeRefused('rate_low', fn () => Invoices::issue($this->freeDraft($this->bright, 100), ['day' => '2026-12-16', 'rate' => '0.5'], $this->freeUserId));
        $this->assertFreeRefused('due_before', fn () => Invoices::issue($this->freeDraft($this->bright, 100), ['day' => '2026-12-16', 'rate' => '120', 'due_on' => '2026-12-15'], $this->freeUserId));
        $this->assertFreeRefused('nothing', fn () => Invoices::issue($this->freeDraft($this->bright, 0), ['day' => '2026-12-16', 'rate' => '120'], $this->freeUserId));
    }

    public function test_a_payment_into_a_wallet_with_the_fee_of_the_marketplace(): void
    {
        $invoice = $this->freeInvoice($this->bright, 400_00, $this->website);
        $wallet = $this->freeWallet();
        $receipt = $this->freePay($this->bright, ['wallet_id' => (string) $wallet->getKey(), 'minor' => 400_00, 'fee_minor' => 40_00, 'rate' => '121']);

        $this->assertSame(['minor' => 360_00, 'paisa' => 43_560_00], Wallets::balance($wallet));
        $this->assertSame(4_840_00, $this->freeBalance('5998', $this->website));
        // Booked at 120, came at 121: one taka a dollar gained.
        $this->assertSame(-400_00, $this->freeBalance('4963', $this->website));
        $this->assertSame(0, $this->freeBalance('1100'));
        $this->assertSame(0, $this->freeStand($invoice)['due_minor']);
        $this->assertSame('paid', Invoices::status($invoice, $this->freeStand($invoice)));
        $this->assertSame(48_400_00, Invoices::figures($this->website)['received']);
        $this->assertFreeBooks();

        // Taken back from the general page of vouchers: the wallet and the invoice follow.
        Vouchers::reverse($receipt->voucher, 'ভুল হয়েছিল', $this->freeUserId);
        $this->assertSame(['minor' => 0, 'paisa' => 0], Wallets::balance($wallet));
        $this->assertSame(400_00, $this->freeStand($invoice)['due_minor']);
        $this->assertSame(0, Invoices::figures($this->website)['received']);
        $this->assertFreeBooks();
    }

    public function test_money_in_taka_from_abroad_gives_the_rate_and_the_tax_of_the_bank(): void
    {
        $invoice = $this->freeInvoice($this->bright, 1000_00, $this->website, rate: '122.5');
        // $1,000 less $25 for the transfer; ৳1,07,250 came and the bank took ৳11,700.
        $receipt = $this->freePay($this->bright, ['minor' => 1000_00, 'transfer_minor' => 25_00, 'got_paisa' => 107_250_00, 'tax_paisa' => 11_700_00, 'certificate_no' => 'C-1', 'certificate_got' => true]);

        $this->assertSame('122', Fx::clean((string) $receipt->rate));
        $this->assertSame(107_250_00, $this->freeAccountBalance($this->freeBank));
        $this->assertSame(11_700_00, $this->freeBalance('1185'));
        $this->assertSame(3_050_00, $this->freeBalance('5999', $this->website));
        $this->assertSame(500_00, $this->freeBalance('5997', $this->website));
        $this->assertSame(0, $this->freeStand($invoice)['due_paisa']);
        $this->assertNotNull($receipt->certificate_got_at);
        $this->assertFreeBooks();
    }

    public function test_odd_rates_and_parts_in_euro_always_end_at_nothing(): void
    {
        $invoice = $this->freeInvoice($this->bright, 1000_01, null, 'EUR', '131.4567');
        $wallet = $this->freeWallet('Wise', 'EUR');
        $this->assertSame(Fx::paisa(1000_01, '131.4567'), $invoice->total_paisa);
        $receipts = [];

        foreach ([[333_33, '130.0001'], [333_33, '132.9999'], [0_07, '129.3333'], [333_28, '131.4568']] as [$minor, $rate]) {
            $receipts[] = $this->freePay($this->bright, ['wallet_id' => (string) $wallet->getKey(), 'minor' => $minor, 'fee_minor' => intdiv($minor, 9), 'rate' => $rate], 'EUR');
            $this->assertFreeBooks();
        }

        $this->assertSame(['paid_minor' => 1000_01, 'paid_paisa' => $invoice->total_paisa, 'due_minor' => 0, 'due_paisa' => 0], $this->freeStand($invoice));
        $this->assertSame(0, $this->freeBalance('1100'));
        $this->assertFreeRefused('nothing_due', fn () => $this->freePay($this->bright, ['minor' => 1_00, 'got_paisa' => 130_00], 'EUR'));

        // The first of them undone and paid again another way: at nothing once more.
        Vouchers::reverse($receipts[0]->voucher, 'ভুল হয়েছিল', $this->freeUserId);
        $this->assertSame(333_33, $this->freeStand($invoice)['due_minor']);
        $this->assertFreeBooks();
        $this->freePay($this->bright, ['minor' => 333_33, 'got_paisa' => 44_000_01], 'EUR');
        $this->assertSame(0, $this->freeStand($invoice)['due_paisa']);
        $this->assertFreeBooks();
    }

    public function test_the_oldest_invoice_first_the_ticked_ones_and_the_rest_ahead(): void
    {
        $old = $this->freeInvoice($this->bright, 100_00, $this->website, day: '2026-12-10');
        $new = $this->freeInvoice($this->bright, 200_00, $this->support, day: '2026-12-12', rate: '122');
        $wallet = $this->freeWallet();
        $to = ['wallet_id' => (string) $wallet->getKey(), 'rate' => '121'];
        // Two projects in one payment: fees and differences go with their part.
        $this->freePay($this->bright, $to + ['minor' => 150_00, 'fee_minor' => 15_00]);
        $this->assertSame([0, 150_00], [$this->freeStand($old)['due_minor'], $this->freeStand($new)['due_minor']]);
        $this->assertSame([1_210_00, 605_00], [$this->freeBalance('5998', $this->website), $this->freeBalance('5998', $this->support)]);
        $this->assertSame([-100_00, 50_00], [$this->freeBalance('4963', $this->website), $this->freeBalance('5997', $this->support)]);
        $this->assertFreeBooks();

        $third = $this->freeInvoice($this->bright, 50_00, null, day: '2026-12-13');
        $this->freePay($this->bright, $to + ['minor' => 50_00, 'invoice_ids' => [(string) $third->getKey()]]);
        $this->assertSame([150_00, 0], [$this->freeStand($new)['due_minor'], $this->freeStand($third)['due_minor']]);

        $this->assertFreeRefused('more_than_due_rest', fn () => $this->freePay($this->bright, $to + ['minor' => 200_00]));
        $this->freePay($this->bright, $to + ['minor' => 200_00, 'rest_ahead' => true, 'project_id' => (string) $this->website->getKey()]);
        $this->assertSame(0, $this->freeStand($new)['due_minor']);
        $this->assertSame(6_050_00, Invoices::figures($this->website)['advance']);
        $this->assertFreeBooks();
        $this->assertFreeRefused('before_invoice', function () use ($to) {
            $this->freeInvoice($this->bright, 100_00, day: '2026-12-22');
            $this->freePay($this->bright, $to + ['minor' => 100_00]);
        });
    }

    public function test_an_advance_pays_an_invoice_and_goes_back(): void
    {
        $wallet = $this->freeWallet();
        $first = $this->freePay($this->bright, ['advance' => true, 'day' => '2026-12-05', 'wallet_id' => (string) $wallet->getKey(), 'minor' => 100_00, 'rate' => '118', 'project_id' => (string) $this->website->getKey()]);
        $this->freePay($this->bright, ['advance' => true, 'day' => '2026-12-06', 'minor' => 50_00, 'got_paisa' => 6_100_00]);
        $this->assertFreeBooks();
        $invoice = $this->freeInvoice($this->bright, 120_00, $this->website);

        $this->assertFreeRefused('more_than_due', fn () => Receipts::use($invoice, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-20', 'minor' => 130_00], $this->freeUserId));
        $this->assertFreeRefused('before_invoice', fn () => Receipts::use($invoice, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-15'], $this->freeUserId));
        $use = Receipts::use($invoice, ['form_key' => $key = (string) Str::uuid(), 'day' => '2026-12-20'], $this->freeUserId);
        $this->assertSame((string) $use->getKey(), (string) Receipts::use($invoice, ['form_key' => $key, 'day' => '2026-12-20'], $this->freeUserId)->getKey());
        // $100 at 118 and $20 at 122 against $120 at 120: ৳160 lost.
        $this->assertSame(160_00, $this->freeBalance('5997', $this->website));
        $this->assertSame(0, $this->freeStand($invoice)['due_paisa']);
        $this->assertSame(30_00, (int) Receipts::lots($this->agency, $this->bright)->sum('left_minor'));
        $this->assertSame(['invoiced' => 14_400_00, 'received' => 11_800_00, 'due' => 0, 'advance' => 0], Invoices::figures($this->website));
        $this->assertFreeBooks();

        // An advance that was used is not taken back before its use.
        $this->assertFreeRefused('advance_used', fn () => Vouchers::reverse($first->voucher, 'ভুল হয়েছিল', $this->freeUserId));

        $back = fn (array $more) => Receipts::refund($this->agency, $this->bright, $more + ['form_key' => (string) Str::uuid(), 'day' => '2026-12-21', 'currency' => 'USD', 'minor' => 10_00], $this->freeUserId);
        $this->assertFreeRefused('more_than_advance', fn () => $back(['minor' => 31_00, 'wallet_id' => (string) $wallet->getKey()]));
        $this->assertFreeRefused('paid', fn () => $back(['account_id' => $this->freeBank]));
        $back(['wallet_id' => (string) $wallet->getKey()]);
        $this->assertSame(['minor' => 90_00, 'paisa' => 10_620_00], Wallets::balance($wallet));
        $this->assertFreeBooks();
        $last = $back(['minor' => 20_00, 'account_id' => $this->freeBank, 'paid_paisa' => 2_500_00]);
        $this->assertSame(0, $this->freeBalance('2190'));
        $this->assertFreeBooks();

        Vouchers::reverse($last->voucher, 'ভুল হয়েছিল', $this->freeUserId);
        Vouchers::reverse($use->voucher, 'ভুল হয়েছিল', $this->freeUserId);
        $this->assertSame(120_00, $this->freeStand($invoice)['due_minor']);
        $this->assertSame(140_00, (int) Receipts::lots($this->agency, $this->bright)->sum('left_minor'));
        $this->assertFreeBooks();
    }

    public function test_an_invoice_is_taken_back_and_its_money_becomes_an_advance(): void
    {
        $draft = Invoices::draft($this->agency, ['party_id' => (string) $this->bright->getKey(), 'project_id' => (string) $this->website->getKey(), 'currency' => 'USD', 'lines' => Milestones::lines([$this->design])], $this->freeUserId);
        $this->assertSame((string) $draft->getKey(), (string) $this->design->refresh()->invoice_id);
        $invoice = Invoices::issue($draft, ['day' => '2026-12-16', 'rate' => '120'], $this->freeUserId);
        $pay = $this->freePay($this->bright, ['minor' => 100_00, 'got_paisa' => 12_100_00]);

        $this->assertFreeRefused('payment_first', fn () => Vouchers::reverse($invoice->voucher, 'ভুল হয়েছিল', $this->freeUserId));
        $this->assertFreeRefused('paid_on', fn () => Invoices::cancel($invoice, 'কাজটা বাদ হয়েছে', $this->freeUserId));
        $gone = Invoices::cancel($invoice, 'কাজটা বাদ হয়েছে', $this->freeUserId, true);
        $this->assertSame(FreeInvoice::CANCELLED, $gone->state);
        $this->assertSame('কাজটা বাদ হয়েছে', $gone->cancel_reason);
        $this->assertNull($this->design->refresh()->invoice_id);
        $this->assertSame(['invoiced' => 0, 'received' => 12_100_00, 'due' => 0, 'advance' => 12_000_00], Invoices::figures($this->website));
        $this->assertFreeBooks();
        $this->assertFreeRefused('released_first', fn () => Vouchers::reverse($pay->voucher, 'ভুল হয়েছিল', $this->freeUserId));
        $release = FreeReceipt::query()->where('kind', 'release')->firstOrFail();
        $this->assertFreeRefused('invoice_back', fn () => Vouchers::reverse($release->voucher, 'ভুল হয়েছিল', $this->freeUserId));

        // The copy takes the milestone again, once only.
        $copy = Invoices::copy($gone, $this->freeUserId, (string) Str::uuid());
        $this->assertSame((string) $copy->getKey(), (string) $this->design->refresh()->invoice_id);
        $second = Invoices::copy($gone, $this->freeUserId, (string) Str::uuid());
        $this->assertNull($second->lines->first()->source);
        Invoices::issue($copy, ['day' => '2026-12-23', 'rate' => '121'], $this->freeUserId);
        Receipts::use($copy->refresh(), ['form_key' => (string) Str::uuid(), 'day' => '2026-12-23'], $this->freeUserId);
        $this->assertSame(300_00, $this->freeStand($copy)['due_minor']);
        $this->assertFreeBooks();
    }

    public function test_taka_clients_have_no_rate_and_no_difference(): void
    {
        $invoice = $this->freeInvoice($this->shapla, 25_000_50, $this->schoolSite, 'BDT', null);
        $this->freePay($this->shapla, ['got_paisa' => 10_000_25, 'account_id' => $this->freeCash], 'BDT');
        $this->assertFreeRefused('sum_differs', fn () => $this->freePay($this->shapla, ['got_paisa' => 10_00, 'minor' => 20_00], 'BDT'));
        $this->freePay($this->shapla, ['got_paisa' => 14_000_25, 'tax_paisa' => 900_00, 'transfer_minor' => 100_00], 'BDT');
        $this->assertSame(0, $this->freeStand($invoice)['due_minor']);
        $this->assertSame([0, 0], [$this->freeBalance('4963'), $this->freeBalance('5997')]);
        // Into a wallet in taka: what reached it and the fee.
        $wallet = $this->freeWallet('নমুনা ওয়ালেট', 'BDT');
        $this->freePay($this->shapla, ['advance' => true, 'got_paisa' => 900_00, 'fee_minor' => 100_00, 'wallet_id' => (string) $wallet->getKey()], 'BDT');
        $this->assertSame(['minor' => 900_00, 'paisa' => 900_00], Wallets::balance($wallet));
        $this->assertFreeBooks();
    }

    public function test_money_collected_on_another_page_does_not_make_the_books_owe_the_client(): void
    {
        $this->freeInvoice($this->shapla, 5_000_00, $this->schoolSite, 'BDT', null);
        // As on the page of collections (M12): on the client's account, on no invoice of ours.
        Vouchers::create($this->agency, 'collection', ['voucher_date' => '2026-12-18', 'party_id' => (string) $this->shapla->getKey()], [['line_kind' => 'payment', 'account_id' => $this->freeCash, 'amount_paisa' => 4_000_00]], $this->freeUserId);
        $this->assertFreeRefused('party_less', fn () => $this->freePay($this->shapla, ['got_paisa' => 5_000_00], 'BDT'));
        $this->freePay($this->shapla, ['got_paisa' => 1_000_00], 'BDT');
        $this->assertSame(0, $this->freeBalance('1100'));
    }

    public function test_the_demo_rows_can_be_written_twice(): void
    {
        FreeInvoiceDemo::fill($this->agency);
        FreeInvoiceDemo::fill($this->agency);
        $this->assertSame(3, FreeInvoice::query()->count());
        $this->assertFreeBooks();
    }

    /** A business with a fee and a transfer kept in the smallest sums: nothing is lost in the shares. */
    public function test_shares_of_small_sums_add_up(): void
    {
        foreach ([1, 3, 7] as $minor) {
            $this->freeInvoice($this->bright, $minor, $minor === 3 ? $this->support : $this->website, rate: '119.9999');
        }

        $this->freePay($this->bright, ['minor' => 10, 'fee_minor' => 1, 'transfer_minor' => 1, 'got_paisa' => 987]);
        $this->assertFreeBooks();
        $this->freePay($this->bright, ['minor' => 1, 'got_paisa' => 101]);
        $this->assertSame(0, $this->freeBalance('1100'));
        $this->assertFreeBooks();
    }
}
