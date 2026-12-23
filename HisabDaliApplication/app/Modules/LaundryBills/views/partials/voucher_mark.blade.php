{{-- M43.05 On the page of a voucher or a sale: the bill, the order or the claim of a laundry it belongs to. Needs $voucher. Added by hand (batch 27). --}}
@php
    $bill = $voucher->voucher_type === 'sale' ? \App\Modules\LaundryBills\Models\LaundryBill::query()->with('order')->where('voucher_id', $voucher->id)->first() : null;
    $orderId = in_array($voucher->voucher_type, ['collection', 'laundry_refund'], true) ? $voucher->metaValue('laundry_order_id') : null;
    $claim = match ($voucher->voucher_type) {
        'laundry_claim' => \App\Modules\LaundryClaims\Models\LaundryClaim::query()->find($voucher->metaValue('laundry_claim_id')),
        'sale_return' => \App\Modules\LaundryClaims\Models\LaundryClaim::query()->where('letoff_voucher_id', $voucher->id)->first(),
        default => null,
    };
@endphp
@if ($bill)@allowed('service.laundry.bill.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.laundry_bills.show', $bill) }}" class="underline">{{ __('laundry_bills.mark.bill', ['n' => $bill->order?->number()]) }}</a></p>@endallowed
@elseif ($orderId && Route::has('panel.laundry_orders.show'))@allowed('service.laundry.order.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.laundry_orders.show', $orderId) }}" class="underline">{{ __('laundry_bills.mark.advance', ['n' => \App\Support\Display::digits((string) $voucher->metaValue('laundry_order_number'))]) }}</a></p>@endallowed
@elseif ($claim)@allowed('service.laundry.claim.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.laundry_claims.show', $claim) }}" class="underline">{{ __('laundry_bills.mark.claim', ['n' => $claim->number()]) }}</a></p>@endallowed @endif
