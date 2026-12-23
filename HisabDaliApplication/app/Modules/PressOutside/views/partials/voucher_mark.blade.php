{{-- M46.05 On the page of a voucher: the bill of work done outside it was made for. Needs $voucher. Added by hand (batch 29). --}}
@php $outsideBillId = (string) (((array) $voucher->meta)['press_outside_bill_id'] ?? ''); @endphp
@if ($outsideBillId !== '')@allowed('service.press.outside.bill')<p class="mb-4 text-sm"><a href="{{ route('panel.press_outside.bills.show', $outsideBillId) }}" class="btn-link !px-0">{{ __('press_outside.of_voucher') }}</a></p>@endallowed @endif
