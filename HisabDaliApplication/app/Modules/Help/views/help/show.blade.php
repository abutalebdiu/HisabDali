{{--
    M01.07 One help article in the web panel, added by hand: title, the page it is about, the body
    (headings, lists, bold, allowed links only — BR-M01.07-02), the video button when there is one
    (the video needs internet, the text does not), "এই লেখা কি কাজে লেগেছে?" with হ্যাঁ/না (one vote
    per person, a later one replaces it — FR-M01.07-12), more help on the same page, and
    "সমস্যা জানান" with the page and module filled.
--}}
@php
    use App\Support\Display;
    use App\Modules\Help\Support\Screens;
    $back = route('panel.help.index', array_filter(['screen' => $screen]));
@endphp

<x-layouts.panel :title="$article->title()">
    <p class="mb-2"><a href="{{ $back }}" class="text-sm text-emerald-700 hover:underline">← {{ __('help.back') }}</a></p>

    <article class="card">
        <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">{{ $article->title() }}</h1>
        <p class="text-xs text-gray-500 mt-1">{{ __('help.page', ['page' => Screens::name($article->screen_key) ?? $article->screen_key]) }}</p>

        <div class="prose prose-sm max-w-none mt-4 text-gray-800">{!! $article->html() !!}</div>

        @if ($article->video_url)
            <div class="mt-4">
                <a href="{{ $article->video_url }}" target="_blank" rel="noopener noreferrer" class="btn-secondary">▶ {{ __('help.watch_video', ['minutes' => Display::number($article->videoMinutes())]) }}</a>
                <p class="text-xs text-gray-500 mt-1">{{ __('help.video_needs_internet') }}</p>
            </div>
        @endif
    </article>

    <section class="card mt-4">
        <form method="POST" action="{{ route('panel.help.vote', $article) }}" class="flex flex-wrap items-center gap-3">
            @csrf
            <p class="font-medium">{{ __('help.helpful_question') }}</p>
            <button type="submit" name="helpful" value="1" @class(['btn-primary' => $myVote?->helpful === true, 'btn-secondary' => $myVote?->helpful !== true])>{{ __('help.yes') }}</button>
            <button type="submit" name="helpful" value="0" @class(['btn-primary' => $myVote?->helpful === false, 'btn-secondary' => $myVote?->helpful !== false])>{{ __('help.no') }}</button>
        </form>
        @if ($myVote)
            <p class="text-xs text-gray-500 mt-2">{{ __('help.your_vote', ['answer' => $myVote->helpful ? __('help.yes') : __('help.no')]) }}</p>
        @endif
        @error('helpful')<p class="text-sm text-red-600 mt-2">{{ $message }}</p>@enderror
    </section>

    @if ($related->isNotEmpty())
        <section class="mt-4">
            <h2 class="font-semibold mb-2">{{ __('help.related') }}</h2>
            <div class="card p-0 divide-y divide-gray-100">
                @foreach ($related as $other)
                    <a href="{{ route('panel.help.show', $other) }}" class="block px-4 py-3 hover:bg-gray-50">{{ $other->title() }}</a>
                @endforeach
            </div>
        </section>
    @endif

    <p class="mt-4 text-sm">
        <a href="{{ route('panel.feedback.create', array_filter(['screen' => $article->screen_key, 'module' => $article->module_key, 'category' => 'bug'])) }}" class="text-emerald-700 hover:underline">{{ __('help.report_problem') }}</a>
    </p>
</x-layouts.panel>
