{{--
    M01.07 Help in the web panel (twin of PG-A67 "সাহায্য ও মতামত"), added by hand. From top to
    bottom (workflow "Help on a page" 5): search box; "এই পাতার সাহায্য" when opened from a page's
    "?" (MSG-M01.07-02 when it has none); every article grouped by module; the welcome tour steps as
    a list (the coach marks run on the phone, FR-M01.07-07); the helpline card; "মতামত পাঠান" and
    "আমার মতামত". Articles of a module that is off for this business are hidden (FR-M01.07-05).
--}}
@php
    use App\Support\Display;
    use App\Modules\Help\Support\HelpCatalog;
    use App\Modules\Help\Support\HelpMarkup;
    use App\Modules\Help\Support\Screens;
    $total = $groups->flatten()->count();
@endphp

<x-layouts.panel :title="__('help.page_title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-2">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('help.page_title') }}</h1>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.feedback.create', array_filter(['screen' => $screen])) }}" class="btn-primary">{{ __('help.send_feedback') }}</a>
            <a href="{{ route('panel.feedback.index') }}" class="btn-secondary">{{ __('help.my_feedback') }}@if ($myOpen) <span class="ml-1 text-xs text-gray-500">{{ Display::number($myOpen) }}</span>@endif</a>
        </div>
    </div>
    <p class="text-sm text-gray-600 mb-4">{{ __('help.intro') }}</p>

    <form method="GET" action="{{ route('panel.help.index') }}" class="flex gap-2 mb-5" role="search">
        @if ($screen)<input type="hidden" name="screen" value="{{ $screen }}">@endif
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('help.search_placeholder') }}" class="input" aria-label="{{ __('help.search') }}">
        <button type="submit" class="btn-secondary">{{ __('help.search') }}</button>
    </form>

    @if ($screen && $search === '')
        <section class="mb-6">
            <h2 class="font-semibold mb-2">{{ __('help.for_this_page') }} <span class="text-sm font-normal text-gray-500">· {{ Screens::label($screen) }}</span></h2>
            @if ($forScreen->isEmpty())
                <p class="card text-sm text-gray-600">{{ __('help.none_for_page') }}</p>
            @else
                <div class="space-y-2">
                    @foreach ($forScreen as $article)
                        <a href="{{ route('panel.help.show', [$article, 'screen' => $screen]) }}" class="card !p-4 block hover:ring-emerald-300">
                            <p class="font-medium text-gray-900">{{ $article->title() }}</p>
                            <p class="text-sm text-gray-600 mt-1">{{ HelpMarkup::plain($article->body(), 140) }}</p>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    <section class="mb-6">
        <h2 class="font-semibold mb-2">{{ $search === '' ? __('help.all_topics') : __('help.search') }} <span class="text-sm font-normal text-gray-500">· {{ __('help.count', ['count' => Display::number($total)]) }}</span></h2>
        @if ($total === 0)
            <p class="card text-sm text-gray-600">{{ $search === '' ? __('help.empty') : __('help.no_match') }}</p>
        @else
            <div class="space-y-4">
                @foreach ($groups as $moduleKey => $articles)
                    <div>
                        <h3 class="text-sm font-semibold text-gray-700 mb-1">{{ $moduleKey === '' ? __('help.general') : HelpCatalog::moduleLabel($moduleKey) }}</h3>
                        <div class="card p-0 divide-y divide-gray-100">
                            @foreach ($articles as $article)
                                <a href="{{ route('panel.help.show', $article) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                                    <span class="min-w-0">
                                        <span class="block text-gray-900">{{ $article->title() }}</span>
                                        <span class="block text-xs text-gray-500">{{ Screens::name($article->screen_key) ?? $article->screen_key }}@if ($article->video_url) · ▶@endif</span>
                                    </span>
                                    <span class="text-gray-400" aria-hidden="true">›</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    @if ($tour->isNotEmpty())
        <section class="mb-6">
            <details class="card">
                <summary class="cursor-pointer font-semibold">{{ __('help.tour_replay') }}</summary>
                <p class="text-xs text-gray-500 mt-2">{{ __('help.tour_note') }}</p>
                <ol class="mt-3 space-y-2">
                    @foreach ($tour as $step)
                        <li class="flex gap-3">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-xs text-white">{{ Display::number($loop->iteration) }}</span>
                            <span><span class="font-medium">{{ $step->title() }}</span><span class="block text-sm text-gray-600">{{ $step->body() }}</span></span>
                        </li>
                    @endforeach
                </ol>
            </details>
        </section>
    @endif

    @include('help::partials.helpline', ['helpline' => $helpline])
</x-layouts.panel>
