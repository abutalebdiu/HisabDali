{{-- M68.03 Events in numbers (/panel/event_money/report?by=month|occasion|hall). Needs what EventMoneyController::report gives. Added by hand (batch 40). --}}
@php use App\Modules\EventMoney\Support\EventReport; use App\Support\Display; @endphp
<x-layouts.panel :title="__('event_money.report.title')">
    @include('event_bookings::partials.nav', ['at' => 'money'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('event_money.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (EventReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('event_money.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('event_money.report.help.'.$by) }} @if ($cancelled > 0){{ __('event_money.report.cancelled', ['n' => Display::number($cancelled)]) }}@endif</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
