{{-- M65.04 Recharge of a time (/panel/mfs_recharges/report). Needs what MfsRechargeController::report gives. Added by hand (batch 39). --}}
@php use App\Modules\MfsRecharges\Support\RechargeReport; @endphp
<x-layouts.panel :title="__('mfs_recharges.title')">
    @include('mfs_floats::partials.nav', ['at' => 'recharges'])
    @include('mfs_recharges::partials.nav', ['at' => 'report'])
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('mfs_recharges.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (RechargeReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('mfs_recharges.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @include('reports::partials.table')
    @if ($money)<p class="max-w-3xl text-sm text-gray-600">{{ __('mfs_recharges.report.help') }}</p>@endif
</x-layouts.panel>
