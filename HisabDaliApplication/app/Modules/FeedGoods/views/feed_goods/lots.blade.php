{{-- M60.01 Lots of all goods: what is over apart, then what goes out first. Needs $lots, $filters, $companies, $formats. Written by hand (batch 36). --}}
<x-layouts.panel :title="__('feed_goods.lots.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('feed_goods.lots.title') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('feed_goods.lots.intro') }}</p>
    @include('feed_goods::partials.nav', ['at' => 'goods'])
    @include('feed_goods::partials.filters', ['to' => 'panel.feed_goods.lots'])
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.feed_goods.lots', array_filter($filters) + ['export' => $f])])
    @if ($lots['over'] === [] && $lots['good'] === [])<p class="card text-gray-600">{{ \App\Modules\FeedGoods\Support\ClinicWords::say('feed_goods.lots.none') }}</p>@endif
    @if ($lots['over'] !== [])
        <section class="card mb-4 border-rose-200">
            <h2 class="font-semibold text-rose-800">{{ __('feed_goods.lots.over') }}</h2>
            <p class="text-sm text-gray-600">{{ __('feed_goods.lots.over_help') }} @allowed('core.inventory.lot.view')<a href="{{ route('panel.expiry_watch.index', ['tab' => 'over']) }}" class="btn-link !p-0">{{ __('feed_goods.lots.adjust') }}</a>@endallowed</p>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($lots['over'] as $row)@include('feed_goods::partials.lot', $row + ['named' => true])@endforeach</ul>
        </section>
    @endif
    @if ($lots['good'] !== [])
        <section class="card"><h2 class="font-semibold">{{ __('feed_goods.lots.good') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($lots['good'] as $row)@include('feed_goods::partials.lot', $row + ['named' => true])@endforeach</ul>
        </section>
    @endif
</x-layouts.panel>
