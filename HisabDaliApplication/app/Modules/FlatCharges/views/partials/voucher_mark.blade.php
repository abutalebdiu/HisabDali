{{-- M50.02 On the page of a voucher: the flat and the receipt it belongs to. Needs $voucher. Added by hand (batch 31). --}}
@php $flatReceipt = \App\Modules\FlatCharges\Models\FlatReceipt::query()->with('flat')->find($voucher->meta['receipt_id'] ?? null); @endphp
@if ($flatReceipt)@allowed('community.building.charge.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.flat_charges.receipt', $flatReceipt) }}" class="underline">{{ __('flat_charges.mark', ['flat' => $flatReceipt->flat?->label()]) }}</a></p>@endallowed @endif
