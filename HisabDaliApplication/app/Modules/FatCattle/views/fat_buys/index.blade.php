{{-- M59.01 Purchases by day with sums. Needs $buys, $sums, $all, $period, $mayBuy. Added by hand (batch 36). --}}
@php use App\Modules\FatCattle\Support\FatList; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $keep = $period?->query() ?? []; @endphp
<x-layouts.panel :title="__('fat_buys.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('fat_buys.title') }}</h1>
        @if ($mayBuy)<a href="{{ route('panel.fat_buys.create') }}" class="btn-primary">+ {{ __('fat_buys.new') }}</a>@endif
    </div>
    @include('fat_cattle::partials.nav', ['at' => 'buys'])
    @include('livestock_books::partials.period', ['url' => route('panel.fat_buys.index'), 'keep' => []])
    @if ($buys->isEmpty())<p class="card max-w-xl text-gray-600">{{ __($period === null ? 'fat_buys.none' : 'fat_buys.none_then') }}</p>
    @else
        <dl class="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
            <div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('fat_buys.count') }}</dt><dd class="font-semibold">{{ Display::number($all['n']) }}</dd></div>
            @foreach (['price' => $all['price'], 'costs' => $all['toll'] + $all['broker'] + $all['transport'], 'total' => $all['total']] as $k => $v)<div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('fat_buys.sums.'.$k) }}</dt><dd class="font-semibold">{{ Money::show($v) }}</dd></div>@endforeach
        </dl>
        <ul class="card divide-y divide-gray-100 !p-0">
            @foreach ($buys as $buy)
                @php $s = $sums[$buy->getKey()]; $gone = $buy->undone_at !== null; @endphp
                <li><a href="{{ route('panel.fat_buys.show', $buy) }}" @class(['flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50', 'text-gray-500' => $gone])>
                    <span class="min-w-0"><span class="font-medium">{{ Display::date($buy->done_on) }} · {{ FatList::place($buy) }}</span><span class="block text-sm text-gray-600">{{ $gone ? __('fat_buys.undone') : implode(' · ', array_filter([__('fat_buys.n_animals', ['n' => Display::number($s['n'])]), $buy->party?->name])) }}</span></span>
                    @if (! $gone)<span class="shrink-0 text-right"><span class="font-semibold">{{ Money::show($s['total']) }}</span>@if ($s['due'] > 0)<span class="block text-sm text-amber-800">{{ __('fat_buys.sums.due') }}: {{ Money::show($s['due']) }}</span>@endif</span>@endif
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $buys->links() }}</div>
        <p class="mt-4 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.fat_buys.print', $keep) }}">{{ __('dairy_cows.paper.print') }}</a>@if (Access::allows('core.report.report.export'))<a class="btn-link !px-0" href="{{ route('panel.fat_buys.export', $keep) }}">{{ __('dairy_cows.paper.excel') }}</a>@endif</p>
    @endif
    <p class="help mt-4 max-w-3xl">{{ __('fat_buys.help.list') }}</p>
</x-layouts.panel>
