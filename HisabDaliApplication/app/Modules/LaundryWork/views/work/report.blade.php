{{-- M43.03 The work in numbers (/panel/laundry_work/report?by=day|step|member). Needs what LaundryWorkController::report gives. Added by hand (batch 27). --}}
@php use App\Modules\LaundryWork\Support\WorkReport; @endphp
<x-layouts.panel :title="__('laundry_work.nav.report')">
    @include('laundry_work::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('laundry_work.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (WorkReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('laundry_work.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 text-sm text-gray-600">{{ __('laundry_work.report.help.'.$by) }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
