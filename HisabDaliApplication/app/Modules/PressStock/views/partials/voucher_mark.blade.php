{{-- M46.04 On the page of a voucher: the entry of paper and ink it was made for. Needs $voucher. Added by hand (batch 29). --}}
@php $pressUseId = (string) (((array) $voucher->meta)['press_use_id'] ?? ''); @endphp
@if ($pressUseId !== '')@allowed('service.press.stock.view')<p class="mb-4 text-sm"><a href="{{ route('panel.press_stock.uses.show', $pressUseId) }}" class="btn-link !px-0">{{ __('press_stock.of_voucher') }}</a></p>@endallowed @endif
