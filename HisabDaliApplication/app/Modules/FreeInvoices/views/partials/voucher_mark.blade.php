{{-- M47.02 On the page of a voucher: the invoice or the step of money it belongs to. Needs $voucher. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeInvoices\Support\InvoiceKeeper; use App\Modules\FreeInvoices\Support\Receipts;
    $invoice = InvoiceKeeper::invoiceOf($voucher); $receipt = Receipts::of($voucher);
    [$to, $say] = match (true) {
        $invoice !== null => [route('panel.free_invoices.show', $invoice), __('free_invoices.paper.to_invoice')],
        $receipt !== null => [route('panel.free_invoices.receipts.show', $receipt), $receipt->kindLabel()],
        default => [null, null],
    };
@endphp
@if ($to)@allowed('service.freelance.invoice.view')<p class="mb-4 mt-2 text-sm"><a href="{{ $to }}" class="underline">{{ $say }}</a></p>@endallowed @endif
