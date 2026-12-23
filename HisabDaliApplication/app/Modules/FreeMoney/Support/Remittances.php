<?php

namespace App\Modules\FreeMoney\Support;

use App\Models\Business;
use App\Modules\FreeInvoices\Models\FreeReceipt;
use App\Modules\FreeMoney\Models\FreeWithdrawal;
use App\Modules\FreeProjects\Support\Fx;
use Illuminate\Support\Collection;

/**
 * M47.03, M47.06 What came from abroad into the accounts of the business in
 * taka: out of a wallet (withdrawals that arrived) and straight from a
 * client (receipts of M47.02 in foreign money into an account). What only
 * came into a wallet is not here yet: it comes once, on the day it reaches
 * the bank. Nothing is said about tax. Added by hand (batch 29).
 */
final class Remittances
{
    /**
     * By day, both days included. minor is what was sent on after fees in
     * its own money; paisa what reached the account; rate = all the taka
     * (what came, what was taken as fee in taka, and tax) for minor.
     *
     * @return Collection<int, array{day: string, from: string, kind: string, currency: string, minor: int, rate: string, paisa: int, tax_paisa: int, account: string, certificate_no: ?string, paper: bool, paper_on: ?string, voucher_id: string, number: string, link: string}> kind: wallet or client
     */
    public static function rows(Business $business, string $from, string $until): Collection
    {
        $wallets = FreeWithdrawal::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', FreeWithdrawal::ARRIVED)->whereNotNull('account_id')->whereBetween('came_on', [$from, $until])
            ->whereHas('wallet', fn ($q) => $q->where('currency', '<>', Fx::TAKA))->with(['wallet', 'account', 'voucher'])->get()
            ->map(fn (FreeWithdrawal $w) => ['day' => $w->came_on->toDateString(), 'from' => $w->wallet->name, 'kind' => 'wallet', 'currency' => $w->wallet->currency, 'minor' => $w->sentMinor(), 'rate' => (string) Withdrawals::rate($w), 'paisa' => (int) $w->got_paisa, 'tax_paisa' => $w->tax_paisa,
                'account' => (string) $w->account?->label(), 'certificate_no' => $w->certificate_no, 'paper' => $w->paper_on !== null, 'paper_on' => $w->paper_on?->toDateString(), 'voucher_id' => (string) $w->voucher_id, 'number' => (string) $w->voucher?->number, 'link' => route('panel.free_wallets.withdrawals.show', $w), 'at' => (string) $w->created_at]);

        $clients = FreeReceipt::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('kind', FreeReceipt::PAYMENT)->where('currency', '<>', Fx::TAKA)->whereNotNull('account_id')->whereBetween('day', [$from, $until])
            ->with(['party', 'account', 'voucher'])->get()
            ->map(fn (FreeReceipt $r) => ['day' => $r->day->toDateString(), 'from' => (string) $r->party?->name, 'kind' => 'client', 'currency' => $r->currency, 'minor' => $minor = $r->minor - $r->fee_minor - $r->transfer_minor, 'rate' => $minor > 0 ? Fx::rate($r->got_paisa + $r->tax_paisa, $minor) : Fx::clean((string) $r->rate), 'paisa' => $r->got_paisa, 'tax_paisa' => $r->tax_paisa,
                'account' => (string) $r->account?->label(), 'certificate_no' => $r->certificate_no, 'paper' => $r->certificate_got_at !== null, 'paper_on' => $r->certificate_on?->toDateString(), 'voucher_id' => (string) $r->voucher_id, 'number' => (string) $r->voucher?->number, 'link' => route('panel.free_invoices.receipts.show', $r), 'at' => (string) $r->created_at]);

        return $wallets->concat($clients)->sortBy(fn (array $r) => $r['day'].$r['at'])->map(fn (array $r) => array_diff_key($r, ['at' => 0]))->values();
    }
}
