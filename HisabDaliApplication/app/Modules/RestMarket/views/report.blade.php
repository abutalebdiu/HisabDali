{{-- M82.04 The market by day, by thing and what a kilo did cost by week (/panel/rest_market/report). Needs what RestMarketController::report gives. Added by hand (batch 46). --}}
@php use App\Modules\RestMarket\Support\MarketReport; @endphp
<x-layouts.panel :title="__('rest_market.report.title')">
    <p class="mb-2 text-sm print:hidden"><a href="{{ route('panel.rest_market.index') }}" class="btn-link !px-0">← {{ __('rest_market.title') }}</a></p>
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('rest_market.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (MarketReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('rest_market.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @if ($dearer !== [])<div class="card mb-3 max-w-3xl !border-amber-200 !bg-amber-50"><p class="font-medium">{{ __('rest_market.report.dearer') }}</p><ul class="text-sm">@foreach ($dearer as $one)<li>{{ $one }}</li>@endforeach</ul></div>@endif
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('rest_market.report.help.'.$by) }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
