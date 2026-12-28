{{-- M65.02 Matched days of a period, for print and Excel (/panel/mfs_days/report). Needs what MfsDayController::report gives. Added by hand (batch 39). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('mfs_days.report')">
    @include('mfs_floats::partials.nav', ['at' => 'days'])
    @include('reports::partials.frame', ['filters' => null, 'keep' => []])
    @include('reports::partials.table', ['money' => true, 'totals' => null])
    <p class="text-sm text-gray-700">@foreach (['short', 'over', 'open'] as $k){{ __('mfs_days.sums.'.$k) }}: <strong>{{ $k === 'open' ? Money::signed($sums[$k]) : Money::show($sums[$k]) }}</strong>@if (! $loop->last) · @endif @endforeach</p>
</x-layouts.panel>
