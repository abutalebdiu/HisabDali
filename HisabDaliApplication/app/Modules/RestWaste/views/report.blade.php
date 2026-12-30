{{-- M82.04 Wasted food by day, by dish and by reason (/panel/rest_waste/report). Needs what RestWasteController::report gives. Added by hand (batch 46). --}}
@php use App\Modules\RestWaste\Support\WasteReport; @endphp
<x-layouts.panel :title="__('rest_waste.report.title')">
    <p class="mb-2 text-sm print:hidden"><a href="{{ route('panel.rest_waste.index') }}" class="btn-link !px-0">← {{ __('rest_waste.title') }}</a></p>
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('rest_waste.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (WasteReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('rest_waste.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('rest_waste.report.help') }}@if ($sees) {{ __('rest_waste.report.help_cost') }}@endif</p>
    @include('reports::partials.table', ['money' => $sees, 'hadMoney' => false])
</x-layouts.panel>
