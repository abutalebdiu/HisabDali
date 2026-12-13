{{--
    M23.06 Report hub (PG-W19 list). Added by hand (no hisab:crud: the hub has no table).
    Groups in BR-M23.06-03 order, group chips, search q, one card per report
    with its one-line description, the offline badge (MSG-M23.06-10) and the
    file types this person may export. Empty: MSG-M23.06-01; nothing found: MSG-M23.06-13.
--}}
@php
    use App\Support\Display;
    $chip = fn (bool $on) => $on
        ? 'shrink-0 rounded-full border px-3 py-1.5 text-sm border-emerald-600 bg-emerald-50 text-emerald-800 font-medium'
        : 'shrink-0 rounded-full border px-3 py-1.5 text-sm border-gray-200 text-gray-700 hover:border-gray-300';
    $groupLabels = collect($groups)->pluck('label', 'key');
@endphp
<x-layouts.panel :title="__('reports.hub.title')">
    <div class="mb-4">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('reports.hub.title') }}</h1>
        <p class="text-sm text-gray-600">{{ $business->name }} · {{ __('reports.hub.count', ['count' => Display::number($total)]) }}</p>
    </div>

    @if ($total === 0)
        <p class="card text-gray-600">{{ __('reports.hub.empty') }}</p>
    @else
        <form method="GET" action="{{ route('panel.reports.index') }}" class="flex flex-wrap gap-2 mb-3" role="search">
            @if ($group)
                <input type="hidden" name="group" value="{{ $group }}">
            @endif
            <label for="report_q" class="sr-only">{{ __('reports.hub.search') }}</label>
            <input type="search" id="report_q" name="q" value="{{ $q }}" maxlength="40" placeholder="{{ __('reports.hub.search') }}" class="input w-full sm:w-80">
            <button type="submit" class="btn-secondary">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-4 w-4']) {{ __('reports.hub.find') }}</button>
        </form>

        <nav class="flex gap-2 overflow-x-auto pb-1 mb-4" aria-label="{{ __('reports.hub.groups') }}">
            <a href="{{ route('panel.reports.index', array_filter(['q' => $q])) }}" class="{{ $chip($group === null) }}">{{ __('reports.hub.all') }}</a>
            @foreach ($groups as $g)
                <a href="{{ route('panel.reports.index', array_filter(['group' => $g['key'], 'q' => $q])) }}" class="{{ $chip($group === $g['key']) }}">{{ $g['label'] }} ({{ Display::number($g['count']) }})</a>
            @endforeach
        </nav>

        @if ($byGroup === [])
            <p class="card text-gray-600">{{ __('reports.hub.search_empty', ['q' => $q]) }}</p>
        @endif

        @foreach ($byGroup as $key => $entries)
            <section class="mb-5" aria-labelledby="group-{{ $key }}">
                <h2 id="group-{{ $key }}" class="text-sm font-semibold text-gray-500 mb-2">{{ $groupLabels[$key] ?? $key }}</h2>
                <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($entries as $e)
                        <li>
                            @if ($e['url'])
                                <a href="{{ $e['url'] }}" class="card block h-full hover:border-emerald-300">
                            @else
                                <div class="card h-full opacity-70">
                            @endif
                                <div class="flex items-start gap-3">
                                    <span class="h-9 w-9 rounded-lg bg-emerald-50 text-emerald-700 grid place-items-center shrink-0">@include('site.partials.icon', ['name' => 'chart', 'class' => 'h-5 w-5'])</span>
                                    <span class="min-w-0">
                                        <span class="block font-medium">{{ $e['label'] }}</span>
                                        @if ($e['description'] !== '')
                                            <span class="block text-sm text-gray-600">{{ $e['description'] }}</span>
                                        @endif
                                        <span class="mt-2 flex flex-wrap gap-1 text-[11px]">
                                            @if ($e['offline'] === 'local')
                                                <span class="rounded bg-gray-100 px-1.5 py-0.5 text-gray-600">{{ __('reports.hub.offline_badge') }}</span>
                                            @endif
                                            @if (! $e['money_visible'])
                                                <span class="rounded bg-amber-50 px-1.5 py-0.5 text-amber-800">{{ __('reports.hub.no_money_badge') }}</span>
                                            @endif
                                            @foreach ($e['export_formats'] as $f)
                                                <span class="rounded border border-gray-200 px-1.5 py-0.5 text-gray-600">{{ __('reports.export.formats.'.$f) }}</span>
                                            @endforeach
                                        </span>
                                        @unless ($e['url'])
                                            <span class="block mt-1 text-xs text-gray-500">{{ __('reports.hub.no_page') }}</span>
                                        @endunless
                                    </span>
                                </div>
                            @if ($e['url'])
                                </a>
                            @else
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif
</x-layouts.panel>
