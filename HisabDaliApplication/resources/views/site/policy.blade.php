{{-- PG-P05 Terms and privacy. The final legal wording replaces this text (LEG-06). --}}
@php use App\Support\Display; $sections = __('site.'.$page.'.sections'); @endphp

<x-layouts.site :title="__('site.'.$page.'.title')">
    @include('site.partials.page-head', ['heading' => __('site.'.$page.'.title')])

    <section class="mx-auto max-w-6xl px-4 py-12 lg:flex lg:items-start lg:gap-10">
        <nav aria-label="{{ __('site.common.contents') }}" class="hidden lg:block lg:w-64 lg:shrink-0 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-semibold text-gray-900">{{ __('site.common.contents') }}</p>
            <ol class="mt-3 space-y-2 text-sm">
                @foreach ($sections as $i => $section)
                    <li><a class="text-gray-600 hover:text-emerald-700" href="#part-{{ $i + 1 }}">{{ Display::digits($section['title']) }}</a></li>
                @endforeach
            </ol>
        </nav>

        <article class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:p-10 lg:flex-1">
            <div class="space-y-8">
                @foreach ($sections as $i => $section)
                    <div id="part-{{ $i + 1 }}">
                        <h2 class="text-lg font-semibold text-gray-900">{{ Display::digits($section['title']) }}</h2>
                        <p class="mt-2 leading-relaxed text-gray-700">{{ $section['text'] }}</p>
                    </div>
                @endforeach
            </div>
        </article>
    </section>
</x-layouts.site>
