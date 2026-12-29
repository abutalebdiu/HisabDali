{{-- M77.04 On the page of a voucher: the use it was made for. Needs $voucher. Added by hand (batch 45). --}}
@php $diagUseId = (string) (((array) $voucher->meta)['diag_reagent_use_id'] ?? ''); @endphp
@if ($diagUseId !== '')@allowed('health.diagnostic.reagent.view')<p class="mb-4 text-sm"><a href="{{ route('panel.diag_reagents.uses.show', $diagUseId) }}" class="btn-link !px-0">{{ __('diag_reagents.of_voucher') }}</a></p>@endallowed @endif
