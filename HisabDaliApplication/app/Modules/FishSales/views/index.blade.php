{{-- M85.04 Harvests and sales of fish, those without a slip on top (/panel/fish_sales). Needs $sales, $period, $late, $lateCount, $total, $maySell, $mayReport, $mayArots. Added by hand (batch 47). --}}
@php use App\Modules\FishSales\Support\FishSaleSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('fish_sales.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('fish_sales.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('fish_sales.intro') }}</p>
    @if ($maySell)
        <div class="mb-2 grid max-w-3xl grid-cols-2 gap-3">@foreach (['arot', 'wholesale'] as $k)<a href="{{ route('panel.fish_sales.create', ['kind' => $k]) }}" class="btn-primary justify-center !py-4 text-lg">{{ __('fish_sales.new.'.$k) }}</a>@endforeach</div>
        <p class="mb-3 flex flex-wrap gap-x-4 text-sm">@foreach (['retail', 'home', 'given'] as $k)<a href="{{ route('panel.fish_sales.create', ['kind' => $k]) }}" class="btn-link !px-0">{{ __('fish_sales.new.'.$k) }}</a>@endforeach</p>
    @endif
    <p class="mb-4 flex flex-wrap gap-x-4 text-sm">@if ($mayArots)<a href="{{ route('panel.fish_arots.index') }}" class="btn-link !px-0">{{ __('fish_arots.title') }}</a>@endif @if ($mayReport)<a href="{{ route('panel.fish_sales.report') }}" class="btn-link !px-0">{{ __('fish_sales.report.title') }}</a>@endif</p>

    @if ($late->isNotEmpty())
        <section class="mb-5 max-w-3xl" aria-label="{{ __('fish_sales.late') }}"><h2 class="font-semibold text-amber-900">{{ __('fish_sales.late') }} ({{ Display::number($lateCount) }})</h2><p class="mb-2 text-xs text-gray-600">{{ __('fish_sales.late_help', ['n' => Display::number((int) FishSaleSettings::get('late_days'))]) }}</p>
            <ul class="space-y-2">@foreach ($late as $sale)@include('fish_sales::_item')@endforeach</ul></section>
    @endif

    @include('poultry_eggs::partials.period', ['url' => route('panel.fish_sales.index'), 'keep' => []])
    @if ($sales->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('fish_sales.none') }}</p>
    @else
        @if ($total > 0)<p class="mb-3 text-sm">{{ __('fish_sales.sum_period') }}: <strong>{{ Money::show($total) }}</strong></p>@endif
        <ul class="max-w-3xl space-y-2">@foreach ($sales as $sale)@include('fish_sales::_item')@endforeach</ul>
        <div class="mt-4 max-w-3xl">{{ $sales->links() }}</div>
    @endif
</x-layouts.panel>
