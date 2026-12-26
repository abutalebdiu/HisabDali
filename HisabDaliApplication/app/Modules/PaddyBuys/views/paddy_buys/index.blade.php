{{-- M61.01 Purchases of paddy by day with sums. Needs $buys, $rows, $all, $period, $maund, $money, $goods. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\MillRuns\Support\Kilos; use App\Support\Access\Access; use App\Support\Display; $keep = $period->query(); @endphp
<x-layouts.panel :title="__('paddy_buys.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('paddy_buys.title') }}</h1>
        @if (Access::allows('core.purchase.purchase.create'))<a href="{{ route('panel.paddy_buys.create') }}" class="btn-primary">+ {{ __('paddy_buys.new') }}</a>@endif
    </div>
    @include('mill_runs::partials.nav', ['at' => 'buys'])
    @if (! $goods)<p class="card mb-4 max-w-xl text-sm">{{ __('paddy_buys.no_goods') }} <a class="underline" href="{{ route('panel.mill_goods.index') }}">{{ __('mill_goods.title') }}</a></p>@endif
    @include('mill_runs::partials.period', ['url' => route('panel.paddy_buys.index'), 'keep' => []])
    @if ($buys->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('paddy_buys.none_then') }}</p>
    @else
        <dl class="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
            <div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('paddy_buys.sums.kg') }}</dt><dd class="font-semibold">{{ Kilos::text($all['kg'], $maund) }}</dd></div>
            @if ($money)
                <div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('paddy_buys.sums.price') }}</dt><dd class="font-semibold">{{ Money::show($all['price']) }}</dd></div>
                <div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('paddy_buys.sums.average') }}</dt><dd class="font-semibold">{{ Money::show(Kilos::price($all['price'], $all['kg'], $maund)) }}</dd></div>
                <div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('paddy_buys.sums.charges') }}</dt><dd class="font-semibold">{{ Money::show($all['charges']) }}</dd></div>
            @endif
        </dl>
        <ul class="card divide-y divide-gray-100 !p-0">
            @foreach ($buys as $v)
                @php $r = $rows[(string) $v->getKey()]; $gone = ! $v->isPosted(); $url = $r['row'] ? route('panel.paddy_buys.show', $r['row']) : ($money ? route('panel.purchases.show', $v) : null); @endphp
                <li @class(['flex items-start justify-between gap-3 px-4 py-3', 'text-gray-500' => $gone])>
                    <span class="min-w-0">@if ($url)<a class="font-medium text-emerald-800 hover:underline" href="{{ $url }}">{{ $v->party?->name ?? __('paddy_buys.no_party') }}</a>@else<span class="font-medium">{{ $v->party?->name ?? __('paddy_buys.no_party') }}</span>@endif
                        <span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($v->voucher_date), implode(', ', array_unique($r['names'])), $r['row']?->sacks ? __('paddy_buys.n_sacks', ['n' => Display::number($r['row']->sacks)]) : null, $gone ? __('paddy_buys.undone') : ($r['row'] ? null : __('paddy_buys.common'))])) }}</span></span>
                    <span class="shrink-0 text-right"><span class="font-semibold">{{ Kilos::text($r['kg'], $maund) }}</span>@if ($money && ! $gone)<span class="block text-sm text-gray-600">{{ Money::show($r['price']) }}</span>@if ($v->total_paisa > $v->paid_paisa)<span class="block text-sm text-amber-800">{{ __('paddy_buys.sums.due') }}: {{ Money::show($v->total_paisa - $v->paid_paisa) }}</span>@endif @endif</span>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $buys->links() }}</div>
        <p class="mt-4 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.paddy_buys.print', $keep) }}">{{ __('mill_runs.paper.print') }}</a>@if (Access::allows('core.report.report.export'))<a class="btn-link !px-0" href="{{ route('panel.paddy_buys.export', $keep) }}">{{ __('mill_runs.paper.excel') }}</a>@endif</p>
    @endif
    <p class="help mt-4 max-w-3xl">{{ __('paddy_buys.help.list') }}</p>
</x-layouts.panel>
