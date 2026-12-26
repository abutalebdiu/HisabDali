{{-- M64.02 Who owes for which site, the oldest first. Needs $customers, $q, $all, $any, $total, $mayManage, $formats. Written by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $day = fn (string $d) => Display::date(\Carbon\CarbonImmutable::parse($d)); @endphp
<x-layouts.panel :title="__('site_credits.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('site_credits.title') }}</h1>
        @if ($mayManage)<a href="{{ route('panel.customer_sites.create') }}" class="btn-primary">+ {{ __('site_credits.add') }}</a>@endif
    </div>
    @include('build_goods::partials.nav', ['at' => 'sites'])
    @if (! $any)
        <p class="card max-w-2xl text-gray-600">{{ __('site_credits.none') }}</p>
    @else
        <p class="mb-3"><span class="text-gray-600">{{ __('site_credits.owed_all') }}</span> <span class="text-2xl font-semibold">{{ Money::show($total) }}</span> <span class="text-sm text-gray-600">{{ __('site_credits.intro') }}</span></p>
        <form method="GET" action="{{ route('panel.site_credits.index') }}" class="mb-3 flex flex-wrap items-center gap-2 print:hidden" role="search"><input type="search" name="q" value="{{ $q }}" placeholder="{{ __('ui.search_placeholder') }}" class="input max-w-64" aria-label="{{ __('ui.search') }}">@if ($all)<input type="hidden" name="all" value="1">@endif<button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
            <a href="{{ route('panel.site_credits.index', array_filter(['q' => $q, 'all' => $all ? null : 1])) }}" class="btn-link">{{ __($all ? 'site_credits.open_only' : 'site_credits.all') }}</a> <a href="{{ route('panel.site_credits.report') }}" class="btn-link">{{ __('site_credits.buttons.report') }}</a></form>
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.site_credits.index', array_filter(['q' => $q, 'all' => $all ? 1 : null]) + ['export' => $f])])
        @if ($customers === [])<p class="card text-gray-600">{{ __('ui.no_match') }}</p>@endif
        <ul class="space-y-3">
            @foreach ($customers as $c)
                <li class="card">
                    <a href="{{ route('panel.site_credits.customer', $c['party']->id) }}" class="flex flex-wrap items-baseline justify-between gap-2"><span class="font-semibold underline decoration-gray-300">{{ $c['party']->name }}</span><span><span class="text-sm text-gray-600">{{ __($c['owed'] < 0 ? 'site_credits.ahead' : 'site_credits.owed') }}</span> <span class="font-semibold">{{ Money::show(abs($c['owed'])) }}</span></span></a>
                    <ul class="mt-2 divide-y divide-gray-100 text-sm">
                        @foreach ($c['sites'] as $r)<li><a href="{{ route('panel.site_credits.show', $r['site']->id) }}" class="flex items-baseline justify-between gap-3 py-2"><span>{{ $r['site']->name }}@unless ($r['site']->isOpen()) <span class="rounded-full bg-gray-100 px-2 text-xs">{{ __('site_credits.is_closed') }}</span>@endunless @if ($r['of']['oldest'])<span class="block text-xs text-gray-600">{{ __('site_credits.since', ['day' => $day($r['of']['oldest'])]) }}</span>@endif</span><span class="font-medium">{{ $r['of']['left'] < 0 ? __('site_credits.ahead').' ' : '' }}{{ Money::show(abs($r['of']['left'])) }}</span></a></li>@endforeach
                        @if ($c['none'] !== 0)<li class="flex items-baseline justify-between gap-3 py-2 text-gray-600"><span>{{ __('site_credits.none_site') }}</span><span>{{ $c['none'] < 0 ? __('site_credits.ahead').' ' : '' }}{{ Money::show(abs($c['none'])) }}</span></li>@endif
                    </ul>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
