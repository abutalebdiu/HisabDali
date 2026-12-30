{{-- M70.03, M71.03, M72.03 Wages by person, good, step or month (/panel/…_wages/report). Needs what WorkWageController::report gives. Added by hand (batch 42). --}}
@php use App\Modules\WorkWages\Support\WageReport; @endphp
<x-layouts.panel :title="__('work_wages.titles.'.$trade)">
    @include('work_wages::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('work_wages.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (WageReport::ways($trade) as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('work_wages.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('work_wages.report.help') }}</p>
    @include('reports::partials.table', ['money' => true])
    <p class="text-sm text-gray-600">{{ __('work_wages.once') }}</p>
</x-layouts.panel>
