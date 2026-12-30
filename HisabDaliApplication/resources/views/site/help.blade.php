{{-- PG-P04 Help centre: search, topics whose articles open in their place (help_articles, /admin/help_articles), common questions. --}}
<x-layouts.site :title="__('site.help.title')">
    @include('site.partials.page-head', ['heading' => __('site.help.title'), 'intro' => __('site.help.intro')])

    <section class="mx-auto max-w-6xl px-4 py-12">
        <form method="GET" action="{{ route('site.help') }}" role="search" class="relative max-w-2xl">
            <label for="help_q" class="sr-only">{{ __('site.help.search_button') }}</label>
            <span class="pointer-events-none absolute left-5 top-4 text-gray-400">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-6 w-6'])</span>
            <input id="help_q" type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="{{ __('site.help.search') }}" class="h-14 w-full rounded-2xl border border-gray-200 bg-white pl-14 pr-32 text-base shadow-lg outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200">
            <button type="submit" class="btn-primary absolute right-2 top-2 h-10 w-28 justify-center">{{ __('site.help.search_button') }}</button>
        </form>

        <h2 class="mt-12 text-2xl font-bold text-gray-900">{{ __('site.help.topics_title') }}</h2>
        @if ($topics === [])
            <p class="mt-6 rounded-2xl border border-gray-200 bg-white p-6 text-gray-600 shadow-sm">{{ __('site.help.no_result') }} <a class="font-medium text-emerald-700 hover:underline" href="{{ route('site.contact') }}">{{ __('site.nav.contact') }}</a></p>
        @else
            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($topics as $topic)
                    <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm transition hover:shadow-md">
                        <div class="flex items-center gap-3">
                            @include('site.partials.icon-tile', ['icon' => 'doc', 'size' => 'h-10 w-10'])
                            <h3 class="font-semibold text-gray-900">{{ $topic['title'] }}</h3>
                        </div>
                        <ul class="mt-4 space-y-2 text-sm text-gray-600">
                            @foreach ($topic['articles'] as $article)
                                <li>
                                    @if ($article['html'] !== null)
                                        <details class="group" @if ($query !== '' && count($topics) === 1 && count($topic['articles']) === 1) open @endif>
                                            <summary class="flex cursor-pointer list-none gap-2 hover:text-emerald-700"><span class="mt-0.5 text-emerald-600 transition group-open:rotate-90">@include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</span><span class="min-w-0 flex-1">{{ $article['title'] }}</span></summary>
                                            <div class="mb-3 pl-6">@include('policies::policies._rendered', ['html' => $article['html']])</div>
                                        </details>
                                    @else
                                        {{ $article['title'] }}
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <section class="bg-gray-50">
        <div class="mx-auto max-w-3xl px-4 py-14">
            @include('site.partials.section-head', ['title' => __('site.help.faq_title'), 'center' => true])
            <div class="mt-8">@include('site.partials.faq', ['items' => __('site.help.faq')])</div>

            <div class="mt-10 flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:flex-row sm:items-center">
                @include('site.partials.icon-tile', ['icon' => 'chat'])
                <div class="sm:flex-1">
                    <p class="font-semibold text-gray-900">{{ __('site.common.still_title') }}</p>
                    <p class="text-sm text-gray-600">{{ __('site.common.still_text') }}</p>
                </div>
                <a href="{{ route('site.contact') }}" class="btn-primary h-11 justify-center px-5">{{ __('site.nav.contact') }}</a>
            </div>
        </div>
    </section>
</x-layouts.site>
