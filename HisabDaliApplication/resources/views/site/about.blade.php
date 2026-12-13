{{-- PG-P09 About us. --}}
<x-layouts.site :title="__('site.about.title')">
    @include('site.partials.page-head', ['heading' => __('site.about.title'), 'intro' => __('site.tagline')])

    <section class="mx-auto max-w-6xl px-4 py-14 grid gap-6 lg:grid-cols-2">
        @foreach ([['🏢', 'who'], ['🎯', 'mission']] as [$emoji, $key])
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
                @include('site.partials.icon-tile', ['emoji' => $emoji])
                <h2 class="mt-4 text-xl font-bold text-gray-900">{{ __('site.about.'.$key.'_title') }}</h2>
                <p class="mt-2 leading-relaxed text-gray-600">{{ __('site.about.'.$key.'_text') }}</p>
            </div>
        @endforeach
    </section>

    <section class="bg-gray-50">
        <div class="mx-auto max-w-6xl px-4 py-14">
            @include('site.partials.section-head', ['title' => __('site.about.how_title')])
            <ul class="mt-8 grid gap-5 sm:grid-cols-3">
                @foreach (__('site.about.how') as $point)
                    <li class="flex gap-3 rounded-2xl border border-gray-200 bg-white p-6 text-sm leading-relaxed text-gray-700 shadow-sm">
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-emerald-600 text-white">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4'])</span>
                        <span class="min-w-0 flex-1">{{ $point }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    @include('site.partials.cta')
</x-layouts.site>
