{{-- M40.04 On the page of a voucher: the night or the month of the garage it was made for. Needs $voucher. Added by hand (batch 26). --}}
@php $chargeRow = \App\Modules\ChargingGarage\Support\ChargingKeeper::rowOf($voucher); $chargeIsBill = $chargeRow instanceof \App\Modules\ChargingGarage\Models\ChargingBill; @endphp
@if ($chargeRow)
    @php $chargeWords = $chargeIsBill ? __('charging.voucher_month', ['name' => $chargeRow->vehicle?->name, 'month' => \App\Modules\Budgets\Support\Months::label($chargeRow->month())]) : __('charging.voucher_of', ['name' => $chargeRow->vehicle_name, 'day' => \App\Support\Display::date($chargeRow->night_on)]); @endphp
    <p class="mb-4 text-sm text-gray-700">@allowed('transport.charging.log.view')<a href="{{ route($chargeIsBill ? 'panel.charging.bills.show' : 'panel.charging.logs.show', $chargeRow) }}" class="btn-link !px-0">{{ $chargeWords }}</a>@else{{ $chargeWords }}@endallowed</p>
@endif
