{{-- M44.05 Profit by group or package (/panel/travel_costs/report?by=group|package&ahead=1). Needs what TravelCostController::report gives. Added by hand (batch 28). --}}
@php use App\Modules\TravelCosts\Support\CostReport; @endphp
<x-layouts.panel :title="__('travel_costs.nav.report')">
    @include('travel_costs::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('travel_costs.report.by') }}</label><select id="r_by" name="by" class="input">@foreach (CostReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('travel_costs.report.by_'.$key) }}</option>@endforeach</select></div>
        <label class="flex items-center gap-2 py-2 text-sm"><input type="checkbox" name="ahead" value="1" class="size-5" @checked($ahead)>{{ __('travel_costs.report.ahead') }}</label>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('travel_costs.report.help') }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
