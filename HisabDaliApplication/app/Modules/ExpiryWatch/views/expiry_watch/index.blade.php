{{-- M60.04 What is out of date and what soon will be. Needs $lots, $tab, $counts, $filters, $companies, $today, $costs (null = may not be seen), $returns, $formats. Written by hand (batch 37). --}}
@php
    use App\Modules\ExpiryWatch\Support\Watch; use App\Modules\Ledger\Support\Money; use App\Modules\Lots\Support\LotView; use App\Modules\Stock\Support\StockQty; use App\Support\Access\Access; use App\Support\Display;
    $more = array_filter($filters);
    // Batch 46 (M83.04): a pharmacy gives it to the company and waits for the answer.
    $toCompany = \App\Modules\FeedGoods\Support\ShopWords::pharmacy() && Access::allows('commerce.pharmacy.return.record');
    $word = fn (string $t) => __('expiry_watch.tabs.'.($t === Watch::OVER ? 'over' : 'within'), ['n' => Display::number((int) $t)]);
@endphp
<x-layouts.panel :title="__('expiry_watch.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('expiry_watch.title') }}</h1>
        @allowed('core.business.settings.update')<a href="{{ route('panel.expiry_watch.days') }}" class="btn-link print:hidden">{{ __('expiry_watch.days.title') }}</a>@endallowed
    </div>
    @include('feed_goods::partials.nav', ['at' => 'expiry'])
    <nav class="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-4 print:hidden" aria-label="{{ __('expiry_watch.which') }}">
        @foreach ($counts as $t => $n)
            <a href="{{ route('panel.expiry_watch.index', ['tab' => $t] + $more) }}" @if ((string) $t === $tab) aria-current="page" @endif @class(['card !p-3 text-center', '!border-emerald-600 bg-emerald-50' => (string) $t === $tab])>
                <span @class(['block text-2xl font-semibold', 'text-rose-700' => $t === Watch::OVER && $n > 0])>{{ Display::number($n) }}</span><span class="block text-sm text-gray-700">{{ $word((string) $t) }}</span></a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('panel.expiry_watch.index') }}" class="mb-3 grid gap-2 sm:flex sm:flex-wrap sm:items-center print:hidden" role="search">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <select name="kind" class="input sm:max-w-44" aria-label="{{ __('feed_goods.fields.kind') }}"><option value="">{{ __('feed_goods.all') }}</option>@foreach (\App\Modules\FeedGoods\Support\ShopWords::kinds(\App\Modules\FeedGoods\Models\FeedGood::EXPIRES) as $key)<option value="{{ $key }}" @selected($filters['kind'] === $key)>{{ __('feed_goods.options.kind.'.$key) }}</option>@endforeach</select>
        @if ($companies !== [])<select name="company" class="input sm:max-w-56" aria-label="{{ __('feed_goods.fields.company_name') }}"><option value="">{{ __('feed_goods.any_company') }}</option>@foreach ($companies as $key => $name)<option value="{{ $key }}" @selected($filters['company'] === (string) $key)>{{ $name }}</option>@endforeach</select>@endif
        <button type="submit" class="btn-secondary">{{ __('feed_goods.filter') }}</button>
        @if ($more !== [])<a href="{{ route('panel.expiry_watch.index', ['tab' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.expiry_watch.index', ['tab' => $tab, 'export' => $f] + $more)])
    @if ($tab === Watch::OVER && $counts[Watch::OVER] > 0)<p class="mb-3 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900" role="note">{{ \App\Modules\FeedGoods\Support\ShopWords::say('expiry_watch.over_help') }}</p>@endif
    @if ($lots->isEmpty())
        <p class="card text-gray-600">{{ \App\Modules\FeedGoods\Support\ShopWords::say($tab === Watch::OVER ? 'expiry_watch.none_over' : 'expiry_watch.none') }}</p>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($lots as $lot)
                @php $id = (string) $lot->id; $company = Watch::company($lot, $companies); $source = $lot->source_type === 'purchase' && ! Access::allows('core.purchase.purchase.view') ? null : LotView::sourceUrl($lot); @endphp
                <li class="card space-y-2 text-sm">
                    <p class="flex items-start justify-between gap-3">
                        <span class="min-w-0"><span class="block font-semibold">{{ $lot->item->name }}</span><span class="block text-gray-600">{{ implode(' · ', array_filter([Watch::kind($lot), $company])) }}</span></span>
                        <span class="shrink-0 text-right"><span class="block text-lg font-semibold">{{ StockQty::text($lot->item, $lot->qty_balance) }}</span>@if (isset($costs[$id]))<span class="block text-xs text-gray-600">{{ __('expiry_watch.paid', ['sum' => Money::show($costs[$id])]) }}</span>@endif</span>
                    </p>
                    <p><span @class(['font-medium', 'text-rose-700' => $lot->isExpired($today)])>{{ Display::date($lot->expires_on) }}</span> · {{ Watch::left($lot, $today) }}</p>
                    <p class="text-gray-600"><a href="{{ route('panel.lots.show', $lot) }}" class="underline decoration-gray-300">{{ \App\Modules\FeedGoods\Support\ShopWords::say('feed_goods.lots.lot', ['no' => $lot->lot_no]) }}</a> · @if ($lot->party){{ $lot->party->name }} · @endif @if ($source)<a href="{{ $source }}" class="underline decoration-gray-300">{{ LotView::source($lot) }}</a>@else{{ LotView::source($lot) }}@endif</p>
                    <div class="flex flex-wrap gap-2 print:hidden">
                        @if ($toCompany)<a href="{{ route('panel.med_returns.create', ['lot' => $id]) }}" class="btn-primary !px-3 !py-1.5">{{ __('med_returns.new') }}</a>@endif
                        @if (isset($returns[$id]))<a href="{{ $returns[$id] }}" class="btn-secondary !px-3 !py-1.5">{{ \App\Modules\FeedGoods\Support\ShopWords::say('expiry_watch.give_back') }}</a>@endif
                        @allowed('core.inventory.stock.adjust')<a href="{{ route('panel.expiry_watch.away', $lot) }}" class="btn-secondary !px-3 !py-1.5">{{ __('expiry_watch.away.title') }}</a>@endallowed
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $lots->links() }}</div>
    @endif
    <p class="mt-4 text-sm text-gray-600">{{ \App\Modules\FeedGoods\Support\ShopWords::say('expiry_watch.law') }}</p>
</x-layouts.panel>
