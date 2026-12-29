{{-- M76.02 On the page of a voucher: the receipt it belongs to. Needs $voucher. Added by hand (batch 44). --}}
@php $visitFee = \App\Modules\ChamberFees\Support\VisitFees::ofVoucher($voucher); @endphp
@if ($visitFee)@allowed('health.chamber.fee.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.chamber_fees.receipt', $visitFee) }}" class="underline">{{ __('chamber_fees.mark') }}</a></p>@endallowed @endif
