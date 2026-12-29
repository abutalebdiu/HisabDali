{{-- M68.05 Things lent in numbers (/panel/gear_hires/report?by=month|gear). Needs what GearHireController::report gives. Added by hand (batch 41). --}}
@php use App\Modules\GearHires\Support\HireReport; @endphp
<x-layouts.panel :title="__('gear_hires.report.title')">
    @include('gear_hires::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('gear_hires.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (HireReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('gear_hires.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('gear_hires.report.help') }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
