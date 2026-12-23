<?php

namespace App\Modules\FreeInvoices\Support;

use App\Models\Voucher;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeReceipt;
use App\Modules\FreeInvoices\Models\FreeReceiptRow;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M47.02 A voucher of an invoice or of a client's money that is taken back,
 * from whatever page. An invoice only when nothing stands paid on it; money
 * only when no invoice and no advance would be left with less than nothing.
 * The wallet looks after itself (FreeMoney\Support\WalletKeeper). Added by
 * hand (batch 29).
 */
final class InvoiceKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, ClientBooks::TYPES, true) || $voucher->party_id === null) {
            return;
        }

        ClientBooks::client((string) $voucher->business_id, (string) $voucher->party_id);

        if ($voucher->voucher_type === 'free_invoice') {
            $invoice = self::invoiceOf($voucher);

            // What was taken back already is refused by the engine.
            if ($invoice?->isIssued() && Invoices::standing([$invoice])[(string) $invoice->getKey()]['paid_minor'] !== 0) {
                self::refuse('payment_first');
            }

            return;
        }

        if (($receipt = Receipts::of($voucher)) !== null && $receipt->stands()) {
            self::receipt($receipt);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'free_invoice' && ($invoice = self::invoiceOf($voucher))?->isIssued()) {
            Invoices::cancelled($invoice, $voucher->reversal_reason ?? null);
        }
    }

    public static function invoiceOf(Voucher $voucher): ?FreeInvoice
    {
        return $voucher->voucher_type === 'free_invoice' ? FreeInvoice::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() : null;
    }

    private static function receipt(FreeReceipt $receipt): void
    {
        $rows = $receipt->rows()->with('invoice')->get();

        foreach (['lot_id' => 'advance_used', 'invoice_id' => 'released_first'] as $column => $reason) {
            foreach ($rows->whereNotNull($column) as $row) {
                $stand = (int) FreeReceiptRow::query()->withoutGlobalScope('business')->standing()->where($column, $row->{$column})->sum('minor');
                $stand - $row->minor < 0 && self::refuse($reason);
                $column === 'invoice_id' && $stand - $row->minor > 0 && ! $row->invoice->isIssued() && self::refuse('invoice_back');
            }
        }
    }

    private static function refuse(string $reason): never
    {
        throw new VoucherException('free_'.$reason, (string) __('free_invoices.errors.'.$reason), ['field' => 'reason']);
    }
}
