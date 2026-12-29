{{-- M73.05 Income and costs by month or fund (/panel/school_costs/report). Needs what SchoolCostController::report() gives. Added by hand (batch 43). --}}
@php use App\Modules\SchoolCosts\Support\SchoolAccounts; @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('school_costs::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="f_by" class="label">{{ __('school_costs.report.by') }}</label><select id="f_by" name="by" class="input">@foreach (SchoolAccounts::BY as $one)<option value="{{ $one }}" @selected($by === $one)>{{ __('school_costs.report.columns.'.$one) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @include('reports::partials.table', ['money' => true])
    <p class="help mt-3 max-w-3xl">{{ __('school_costs.report.note') }}@if ($by === 'fund' && in_array('pay', array_column($columns, 'key'), true)) {{ __('school_costs.report.fund_pay') }}@endif @if (count($columns) < 7) {{ __('school_costs.report.part') }}@endif</p>
</x-layouts.panel>
