{{--
    PG-P05 Terms and privacy, and PG-W23 every other policy and every older version (batch 49). Shows
    what an admin published (PolicyPages::page): the version, its day, what changed, the versions before
    it. While no lawyer has looked at it a small line says that the text is a draft. Without anything
    published the text of the language file stands here (terms and privacy only).
--}}
@php use App\Modules\Policies\Support\PolicyPages; use App\Support\Display; @endphp

<x-layouts.site :title="$title">
    @include('site.partials.page-head', ['heading' => $title])

    <section class="mx-auto max-w-6xl px-4 py-12 lg:flex lg:items-start lg:gap-10">
        <nav aria-label="{{ __('site.common.contents') }}" class="hidden lg:block lg:w-64 lg:shrink-0 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-semibold text-gray-900">{{ __('site.common.contents') }}</p>
            <ol class="mt-3 space-y-2 text-sm">
                @foreach ($parts as $i => $part)
                    <li><a class="text-gray-600 hover:text-emerald-700" href="#part-{{ $i + 1 }}">{{ Display::digits($part) }}</a></li>
                @endforeach
            </ol>
        </nav>

        <article class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:p-10 lg:flex-1">
            @if ($old)
                <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note">{{ __('policies.old_version') }} <a href="{{ PolicyPages::url($type) }}" class="font-medium underline">{{ __('policies.see_live') }}</a></p>
            @endif
            @if ($doc)
                <p class="text-sm text-gray-600">{{ __('policies.version_no', ['version' => Display::digits($doc->version)]) }} · {{ __('policies.effective', ['date' => Display::date($doc->liveDay())]) }}@if ($doc->superseded_at) · {{ __('policies.superseded_on', ['date' => Display::date($doc->superseded_at->copy()->timezone('Asia/Dhaka'))]) }}@endif</p>
            @endif
            @unless ($doc?->lawyerSaw())
                <p class="mt-1 text-xs text-gray-500">{{ __('policies.draft_line') }}</p>
            @endunless
            @if ($doc?->changeSummary())
                <p class="mt-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-900"><span class="font-medium">{{ __('policies.what_changed') }}</span> {{ $doc->changeSummary() }}</p>
            @endif

            @if ($doc)
                <div class="mt-6">@include('policies::policies._rendered', ['html' => $html])</div>
            @else
                <div class="mt-6 space-y-8">
                    @foreach ($sections as $i => $section)
                        <div id="part-{{ $i + 1 }}">
                            <h2 class="text-lg font-semibold text-gray-900">{{ Display::digits($section['title']) }}</h2>
                            <p class="mt-2 leading-relaxed text-gray-700">{{ $section['text'] }}</p>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($history->isNotEmpty())
                <details class="mt-8 border-t border-gray-100 pt-4 text-sm">
                    <summary class="cursor-pointer font-medium text-gray-900">{{ __('policies.other_versions') }}</summary>
                    <ul class="mt-2 space-y-1">
                        @foreach ($history as $other)
                            <li><a href="{{ $other->isLive() ? PolicyPages::url($type) : PolicyPages::url($type, $other->version) }}" class="text-emerald-700 hover:underline">{{ __('policies.version_no', ['version' => Display::digits($other->version)]) }}</a> <span class="text-gray-500">{{ Display::date($other->liveDay()) }}</span></li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </article>
    </section>
</x-layouts.site>
