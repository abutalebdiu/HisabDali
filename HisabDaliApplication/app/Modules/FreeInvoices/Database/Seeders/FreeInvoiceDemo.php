<?php

namespace App\Modules\FreeInvoices\Database\Seeders;

use App\Models\Business;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeInvoices\Support\Receipts;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\Sales\Support\SalesBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Local demo for M47.02, called by the demo seeder of the freelancer
 * (FreeProjects) after the wallets: an invoice in dollars that is partly
 * paid into the wallet, a late one in taka and a draft. Sums and rates are
 * invented and marked নমুনা. Safe to run again. Added by hand (batch 29).
 */
final class FreeInvoiceDemo
{
    public static function fill(Business $business): void
    {
        if (FreeInvoice::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $user = (string) $business->owner_id;
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $projects = FreeProject::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->inState(...FreeProject::OPEN)->with('party')->orderBy('starts_on')->orderBy('name')->get();
        $draft = fn (FreeProject $p, string $words, int $minor) => Invoices::draft($business, ['party_id' => (string) $p->party_id, 'project_id' => (string) $p->getKey(), 'currency' => $p->currency, 'lines' => [['words' => $words, 'qty' => '1', 'price_minor' => $minor]]], $user);

        if (($foreign = $projects->first(fn (FreeProject $p) => $p->isForeign())) !== null) {
            $invoice = Invoices::issue($draft($foreign, 'Sample: first part of the work', 300_00), ['day' => $day(12), 'rate' => '121.5'], $user);
            $wallet = FreeWallet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('currency', $foreign->currency)->where('active', true)->orderBy('created_at')->first();
            $pay = ['form_key' => (string) Str::uuid(), 'day' => $day(5), 'currency' => $foreign->currency, 'minor' => 200_00, 'fee_minor' => 20_00, 'invoice_ids' => [(string) $invoice->getKey()], 'note' => 'নমুনা'];
            Receipts::pay($business, $foreign->party, $pay + ($wallet === null ? ['account_id' => SalesBook::cashAccountId($business), 'got_paisa' => 21_960_00] : ['wallet_id' => (string) $wallet->getKey(), 'rate' => '122']), $user);
            $draft($foreign, 'Sample: second part of the work', 250_00);
        }

        if (($local = $projects->first(fn (FreeProject $p) => ! $p->isForeign())) !== null) {
            Invoices::issue($draft($local, 'নমুনা: ওয়েবসাইটের কাজ', 15_000_00), ['day' => $day(25)], $user);
        }
    }
}
