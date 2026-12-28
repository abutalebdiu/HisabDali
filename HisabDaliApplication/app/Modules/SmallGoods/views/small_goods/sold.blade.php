{{-- M66.02 Which small goods sell, which stand long, which are nearly out. Needs $period, $rows, $slow, $low, $slowDays, $formats. Written by hand (batch 39). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\StockQty; use App\Support\Display; use Carbon\CarbonImmutable; $days = ['period' => $period->preset] + ($period->preset === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []); @endphp
<x-layouts.panel :title="__('small_goods.sold.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('small_goods.sold.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('small_goods.sold.help') }}</p>
    @include('book_goods::partials.nav', ['at' => 'sold'])
    @include('book_goods::partials.period', ['route' => 'panel.small_goods.sold', 'keep' => []])
    <section class="card mb-4 max-w-3xl text-sm"><h2 class="font-semibold">{{ __('small_goods.sold.top') }}</h2>
        @if ($rows->isEmpty())<p class="mt-1 text-gray-600">{{ __('small_goods.sold.none') }}</p>@else
            @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.small_goods.sold', $days + ['export' => $f])])
            <ul class="mt-1 divide-y divide-gray-100">@foreach ($rows as $r)<li class="flex justify-between gap-3 py-1.5"><a href="{{ route('panel.book_goods.show', $r['good']->item_id) }}" class="underline decoration-gray-300">{{ $r['good']->item->name }}</a><span class="text-right"><span class="font-medium">{{ StockQty::text($r['good']->item, $r['qty']) }}</span> · {{ Money::show($r['paisa']) }}<span class="block text-xs text-gray-600">{{ __('small_goods.sold.left', ['left' => StockQty::text($r['good']->item, $r['left'])]) }}</span></span></li>@endforeach</ul>@endif</section>
    <section class="card mb-4 max-w-3xl text-sm"><h2 class="font-semibold">{{ __('small_goods.sold.low') }}</h2>
        @if ($low->isEmpty())<p class="mt-1 text-gray-600">{{ __('small_goods.sold.low_none') }}</p>@else<p class="text-gray-600">{{ __('small_goods.sold.low_help') }}</p>
            <ul class="mt-1 divide-y divide-gray-100">@foreach ($low as $good)<li class="flex justify-between gap-3 py-1.5"><a href="{{ route('panel.book_goods.show', $good->item_id) }}" class="underline decoration-gray-300">{{ $good->item->name }}</a><span class="text-amber-800">{{ StockQty::text($good->item, $good->item->stockQty()) }}</span></li>@endforeach</ul>@endif</section>
    <section class="card max-w-3xl text-sm"><h2 class="font-semibold">{{ __('small_goods.sold.slow') }}</h2><p class="text-gray-600">{{ __('small_goods.sold.slow_help', ['n' => Display::number($slowDays)]) }}</p>
        @if ($slow->isEmpty())<p class="mt-1 text-gray-600">{{ __('small_goods.sold.slow_none') }}</p>@endif
        <ul class="mt-1 divide-y divide-gray-100">@foreach ($slow as $r)<li class="flex justify-between gap-3 py-1.5"><a href="{{ route('panel.book_goods.show', $r['good']->item_id) }}" class="underline decoration-gray-300">{{ $r['good']->item->name }}</a><span class="text-right">{{ StockQty::text($r['good']->item, $r['left']) }}<span class="block text-xs text-gray-600">{{ $r['last'] === null ? __('small_goods.sold.never', ['n' => Display::number($r['days'])]) : __('small_goods.sold.last', ['day' => Display::date(CarbonImmutable::parse($r['last'])), 'n' => Display::number($r['days'])]) }}</span></span></li>@endforeach</ul></section>
</x-layouts.panel>
