{{-- M63.05 Sold by instalments in numbers (/panel/sale_plans/report?by=sale|customer|month). Needs what SalePlanController::report gives. Added by hand (batch 38). --}}
@php use App\Modules\SalePlans\Support\PlanReport; @endphp
<x-layouts.panel :title="__('sale_plans.report.title')">
    @include('sale_plans::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('sale_plans.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (PlanReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('sale_plans.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('sale_plans.report.help') }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
