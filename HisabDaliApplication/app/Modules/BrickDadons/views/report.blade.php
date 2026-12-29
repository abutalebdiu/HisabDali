{{-- M72.03 Money given ahead by person, season or month (/panel/brick_dadons/report). Needs what BrickDadonController::report gives. Added by hand (batch 42). --}}
@php use App\Modules\BrickDadons\Support\DadonReport; @endphp
<x-layouts.panel :title="__('brick_dadons.report.title')">
    @include('brick_dadons::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('brick_dadons.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (DadonReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('brick_dadons.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('brick_dadons.report.help') }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
