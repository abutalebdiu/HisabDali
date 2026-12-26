{{-- M62.04 Wages by tailor, garment or day beside the sewing income (/panel/tailor_wages/report). Needs what TailorWageController::report gives. Added by hand (batch 38). --}}
@php use App\Modules\TailorWages\Support\WageReport; use App\Support\Display; @endphp
<x-layouts.panel :title="__('tailor_wages.report.title')">
    @include('tailor_wages::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('tailor_orders.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (WageReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('tailor_wages.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('tailor_wages.report.help') }}</p>
    @include('reports::partials.table', ['money' => true])
    @if ($open > 0)<p class="text-sm text-gray-600">{{ __('tailor_wages.report.open', ['n' => Display::number($open)]) }}</p>@endif
    <p class="text-sm text-gray-600">{{ __('tailor_wages.once') }}</p>
</x-layouts.panel>
