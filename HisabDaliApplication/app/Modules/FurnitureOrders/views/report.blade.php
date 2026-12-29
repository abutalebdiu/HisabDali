{{-- M71.01 Orders in figures (/panel/furniture_orders/report?by=month|what). Needs what FurnitureOrderController::report gives. Added by hand (batch 42). --}}
@php use App\Modules\FurnitureOrders\Support\OrderReport; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('furniture_orders.report.title')">
    @include('furniture_orders::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('furniture_orders.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (OrderReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('furniture_orders.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('furniture_orders.report.help.'.$by) }} @if ($off['n'] > 0){{ __('furniture_orders.report.off', ['n' => Display::number($off['n'])]) }}@if ($see && $off['kept'] > 0) {{ __('furniture_orders.report.off_kept', ['sum' => Money::show($off['kept'])]) }}@endif @if ($cost && $off['cost'] !== 0) {{ __('furniture_orders.report.off_cost', ['sum' => Money::signed($off['cost'])]) }}@endif @endif</p>
    @include('reports::partials.table', ['money' => $see])
</x-layouts.panel>
