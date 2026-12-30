{{-- PG-P02 Features and business types. --}}
<x-layouts.site :title="__('site.features.title')">
    @include('site.partials.page-head', ['heading' => __('site.features.title'), 'intro' => __('site.features.intro')])

    <section class="mx-auto max-w-6xl px-4 py-14">
        @include('site.partials.section-head', ['eyebrow' => __('site.home.eyebrow_features'), 'title' => __('site.features.core_title')])
        <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (__('site.features.items') as $item)
                @include('site.partials.feature-card', ['item' => $item])
            @endforeach
        </div>
    </section>

    <section class="bg-gray-50">
        <div class="mx-auto max-w-6xl px-4 py-14">
            @include('site.partials.section-head', ['eyebrow' => __('site.home.eyebrow_services'), 'title' => __('site.home.services_title'), 'text' => __('site.home.services_text')])
            <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (__('site.home.services') as $group)
                    @include('site.partials.service-group', ['group' => $group])
                @endforeach
            </div>
        </div>
    </section>

    <section id="types" class="mx-auto max-w-6xl px-4 pt-14">
        @include('site.partials.section-head', ['eyebrow' => __('site.home.eyebrow_types', ['count' => \App\Support\Display::number(count(array_filter($types, fn (array $t) => ($t['status'] ?? 'open') === 'open')))]), 'title' => __('site.features.types_title'), 'text' => __('site.home.types_text')])
        <div class="mt-8 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($types as $type)
                @include('site.partials.type-card', ['type' => $type])
            @endforeach
        </div>
        <div class="mt-6 flex justify-center">
            <a href="{{ route('site.types') }}" class="btn-secondary h-11 justify-center px-5">{{ __('site.types.see_all') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
        </div>
    </section>

    @include('site.partials.cta')
</x-layouts.site>
