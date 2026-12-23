{{-- M42.05 On the page of a voucher: the use it was made for. Needs $voucher. Added by hand (batch 26). --}}
@php $salonUseId = (string) (((array) $voucher->meta)['salon_use_id'] ?? ''); @endphp
@if ($salonUseId !== '')@allowed('service.salon.supply.view')<p class="mb-4 text-sm"><a href="{{ route('panel.salon_supplies.show', $salonUseId) }}" class="btn-link !px-0">{{ __('salon_supplies.of_voucher') }}</a></p>@endallowed @endif
