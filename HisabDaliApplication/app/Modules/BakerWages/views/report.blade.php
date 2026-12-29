{{-- M67.05 Wages by month, good or maker (/panel/baker_wages/report). Needs what BakerWageController::report gives. Added by hand (batch 40). --}}
@php use App\Modules\BakerWages\Support\WageReport; @endphp
<x-layouts.panel :title="__('baker_wages.report.title')">
    @include('baker_wages::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('baker_wages.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (WageReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('baker_wages.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('baker_wages.report.help') }}</p>
    @include('reports::partials.table', ['money' => true])
    <p class="text-sm text-gray-600">{{ __('baker_wages.once') }}</p>
</x-layouts.panel>
