{{-- M81.16 What of a membership is kept with this booking, until its bill is there (then the bill says it). Needs $booking and $side (buyer or provider). Added by hand (batch 48). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBills\Support\BillFigures;
    $bp = (int) $booking->term('less_bp'); $feeOff = (int) $booking->term('member_fee_paisa');
@endphp
@if (($bp > 0 || ($feeOff > 0 && $side === 'buyer')) && ! in_array($booking->state, ['done', 'cancelled', 'lapsed'], true))
    <section @class(['mt-5 rounded-2xl border border-teal-200 bg-teal-50 p-4 text-sm text-teal-900' => $side === 'buyer', 'card text-sm' => $side !== 'buyer'])>
        @if ($bp > 0)<p>{{ __('service_members.booking.'.$side, ['percent' => BillFigures::percent($bp), 'provider' => $booking->provider_name]) }}</p>@endif
        @if ($feeOff > 0 && $side === 'buyer')<p>{{ __('service_members.fee_off', ['fee' => Money::show($feeOff)]) }}</p>@endif
    </section>
@endif
