<?php

namespace App\Modules\SellerPayouts\Support;

use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\SellerPayouts\Models\SellerPayout;
use App\Support\Audit\Audit;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M18.08 Files for the one who sends the money: the provider gets every
 * order with its transaction ID, what the seller and what HisabDali gets
 * of it; the bank one line for each payout. They hold whole account
 * numbers, so each download is in the audit log. Added by hand (batch 16).
 */
final class PayoutFiles
{
    public static function orders(SellerPayout $payout): StreamedResponse
    {
        $payout->load(['business', 'account', 'holds.order', 'holds.bill', 'holds.payment']);
        self::audit($payout->number, 1);
        $rest = $payout->offset_paisa;
        $rows = [];

        foreach ($payout->holds as $hold) {
            $sent = $hold->state === PaymentHold::RELEASED;
            $f = $sent ? ['left' => $hold->left(), 'net' => $hold->released_paisa, 'offset' => $hold->offset_paisa] : Holds::figures($hold);

            if (! $sent) {
                $f['offset'] = min($rest, $f['net']);
                $rest -= $f['offset'];
                $f['net'] -= $f['offset'];
            }

            $rows[] = [$payout->number, $payout->business?->name, ...self::account($payout), $hold->number(), $hold->payment?->number, $hold->payment?->txn_id, self::taka($hold->amount_paisa), self::taka($hold->refund_paisa), self::taka($f['left'] - $f['net']), self::taka($f['net'])];
        }

        return self::csv($payout->number, 'orders', $rows);
    }

    public static function approved(): StreamedResponse
    {
        $payouts = SellerPayout::query()->where('state', SellerPayout::APPROVED)->where('net_paisa', '>', 0)->with(['business', 'account'])->orderBy('number')->get();
        self::audit((string) __('seller_payout.states.approved', [], 'bn'), $payouts->count());

        return self::csv('payouts-'.now('Asia/Dhaka')->format('Y-m-d'), 'payouts', $payouts->map(fn (SellerPayout $p) => [$p->number, $p->business?->name, ...self::account($p), $p->orders, self::taka($p->net_paisa)])->all());
    }

    /** @return list<?string> */
    private static function account(SellerPayout $payout): array
    {
        $a = $payout->account;

        // A leading zero must stay a text in a spreadsheet.
        return [$a?->kindLabel('en'), $a?->holder_name, $a === null ? null : "'".$a->number, $a?->bank_name, $a?->branch_name, $a?->routing_no === null ? null : "'".$a->routing_no];
    }

    private static function csv(string $name, string $heads, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($heads, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, array_values((array) __('seller_payout.csv.'.$heads)));

            foreach ($rows as $row) {
                \App\Support\Csv::put($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : (string) $v, $row));
            }

            fclose($out);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function taka(int $paisa): string
    {
        return number_format($paisa / 100, 2, '.', '');
    }

    private static function audit(string $what, int $count): void
    {
        Audit::record('platform.payout.file', null, summary: __('seller_payout.audit.file', ['what' => $what], 'bn'), meta: ['payouts' => $count], business: false);
    }
}
