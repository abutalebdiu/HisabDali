{{-- Front page of the website: Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
    <section class="bg-gray-50">
        <div class="mx-auto max-w-6xl px-4 py-16">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                @include('site.partials.section-head', ['eyebrow' => __('site.home.eyebrow_features'), 'title' => __('site.home.features_title')])
                <a href="{{ route('site.features') }}" class="inline-flex items-center gap-1 text-sm font-medium text-emerald-700 hover:underline">{{ __('site.nav.features') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
            <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (array_slice(__('site.features.items'), 0, 4) as $item)
                    @include('site.partials.feature-card', ['item' => $item])
                @endforeach
            </div>
        </div>
    </section>
