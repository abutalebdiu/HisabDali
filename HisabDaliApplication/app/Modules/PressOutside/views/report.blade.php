{{-- M46.05 Work given outside (/panel/press_outside/report?by=supplier|what|job|month). Needs what PressOutsideBillController::report() gives. Added by hand (batch 29). --}}
@php use App\Modules\PressOutside\Support\OutsideReport; @endphp
<x-layouts.panel :title="__('press_outside.nav.report')">
    @include('press_outside::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('press_outside.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (OutsideReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('press_outside.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('press_outside.report.help') }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
