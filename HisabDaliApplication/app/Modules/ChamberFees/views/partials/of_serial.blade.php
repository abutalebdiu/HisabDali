{{-- M76.02 Beside a serial in the queue (ChamberSerials): what was taken, or the button. Needs $serial; $fees (VisitFees::ofMany) saves a query for each row of a list. Added by hand (batch 44). --}}
@php use App\Modules\ChamberFees\Support\VisitFees; @endphp
@allowed('health.chamber.fee.view')
@php $visitFee = isset($fees) && is_array($fees) ? ($fees[(string) $serial->getKey()] ?? null) : VisitFees::of($serial); @endphp
@if ($visitFee)<a href="{{ route('panel.chamber_fees.receipt', $visitFee) }}" class="btn-link !px-0 text-sm">{{ $visitFee->paid_paisa === 0 ? __('chamber_fees.taken.free') : \App\Modules\Ledger\Support\Money::show($visitFee->paid_paisa) }}</a>
@elseif (in_array($serial->state, ['booked', 'waiting', 'in', 'done'], true))@allowed('health.chamber.fee.take')<a href="{{ route('panel.chamber_fees.take', ['serial' => $serial->getKey()]) }}" class="btn-secondary text-sm">{{ __('chamber_fees.buttons.take') }}</a>@endallowed @endif
@endallowed
