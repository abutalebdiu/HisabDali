{{-- M63.03 The repairs in figures (/panel/repairs/report?by=day|worker|fault|state). Needs what RepairController::report gives. Added by hand (batch 38). --}}
@php use App\Modules\Repairs\Support\RepairReport; @endphp
<x-layouts.panel :title="__('repairs.report.title')">
    @include('repairs::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('repairs.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (RepairReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('repairs.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @if ($by !== 'state')<p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('repairs.report.help') }} @if ($cost){{ __('repairs.report.cost_help') }}@endif</p>@endif
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
