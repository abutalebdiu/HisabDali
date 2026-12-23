<?php

namespace App\Modules\FreeInvoices\Tests;

use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeReceipt;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeInvoices\Support\Receipts;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeMoney\Support\Wallets;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeException;
use App\Modules\FreeProjects\Tests\FreeSetup;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M47.02 The agency of FreeProjects\Tests\FreeSetup with invoices and money of clients. Added by hand (batch 29). */
trait InvoiceSetup
{
    use FreeSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFreelance();
    }

    /** One line over so many cents. @param array<string, mixed> $more */
    protected function freeDraft(Party $client, int $minor, ?FreeProject $project = null, string $currency = 'USD', array $more = []): FreeInvoice
    {
        return Invoices::draft($this->agency, $more + ['party_id' => (string) $client->getKey(), 'project_id' => $project?->getKey(), 'currency' => $currency, 'lines' => [['words' => 'Work', 'qty' => '1', 'price_minor' => $minor]]], $this->freeUserId);
    }

    /** In the books. */
    protected function freeInvoice(Party $client, int $minor, ?FreeProject $project = null, string $currency = 'USD', ?string $rate = '120', string $day = '2026-12-16'): FreeInvoice
    {
        return Invoices::issue($this->freeDraft($client, $minor, $project, $currency), ['day' => $day, 'rate' => $rate], $this->freeUserId);
    }

    protected function freeWallet(string $name = 'Upwork', string $currency = 'USD'): FreeWallet
    {
        $wallet = new FreeWallet;
        $wallet->forceFill(['business_id' => $this->agency->getKey(), 'name' => $name, 'kind' => 'marketplace', 'currency' => $currency, 'active' => true, 'form_key' => (string) Str::uuid()])->save();

        return $wallet;
    }

    /** Into the bank unless a wallet is named. @param array<string, mixed> $more */
    protected function freePay(Party $client, array $more = [], string $currency = 'USD'): FreeReceipt
    {
        return Receipts::pay($this->agency, $client, $more + ['form_key' => (string) Str::uuid(), 'day' => '2026-12-20', 'currency' => $currency] + (isset($more['wallet_id']) ? [] : ['account_id' => $this->freeBank]), $this->freeUserId);
    }

    /** @return array{paid_minor: int, paid_paisa: int, due_minor: int, due_paisa: int} */
    protected function freeStand(FreeInvoice $invoice): array
    {
        return Invoices::standing([$invoice->refresh()])[(string) $invoice->getKey()];
    }

    /** Refused for this reason, and nothing was written. */
    protected function assertFreeRefused(string $reason, Closure $do): void
    {
        $count = fn () => [DB::table('vouchers')->count(), DB::table('free_receipts')->count(), DB::table('free_invoices')->count(), DB::table('free_wallet_moves')->whereNull('undone_at')->count()];
        $before = $count();

        try {
            DB::transaction($do);
        } catch (FreeException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());
            $this->assertSame($before, $count());

            return;
        } catch (VoucherException $e) {
            $this->assertStringContainsString($reason, $e->codeKey);
            $this->assertStringNotContainsString('.errors.', $e->getMessage());
            $this->assertSame($before, $count());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    /** What clients owe and paid ahead by the rows is what the ledger says, and the wallets are 1190. */
    protected function assertFreeBooks(): void
    {
        $due = Invoices::open($this->agency)->sum('due_paisa');
        $this->assertSame((int) $due, $this->freeBalance('1100'), '1100');
        $this->assertSame((int) Receipts::lots($this->agency)->sum('left_paisa'), -$this->freeBalance('2190'), '2190');
        $this->assertSame((int) array_sum(array_column(Wallets::balances((string) $this->agency->getKey()), 'paisa')), $this->freeBalance('1190'), '1190');
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $this->agency->getKey())->sum(DB::raw('debit - credit')));
    }
}
