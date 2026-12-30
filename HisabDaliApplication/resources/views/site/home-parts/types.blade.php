{{-- Front page of the website: Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
    <section id="types" class="bg-gray-50">
        <div class="mx-auto max-w-6xl px-4 py-16">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                @include('site.partials.section-head', ['eyebrow' => __('site.home.eyebrow_types', ['count' => \App\Support\Display::number(count(array_filter($types, fn (array $t) => ($t['status'] ?? 'open') === 'open')))]), 'title' => __('site.home.types_title'), 'text' => __('site.home.types_text')])
                <a href="{{ route('register') }}" class="btn-primary h-11 justify-center px-5 sm:shrink-0">{{ __('site.home.cta_start') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
            <div class="mt-8 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($types as $type)
                    @include('site.partials.type-card', ['type' => $type])
                @endforeach
            </div>
            <div class="mt-6 flex justify-center">
                <a href="{{ route('site.types') }}" class="btn-secondary h-11 justify-center px-5">{{ __('site.types.see_all') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
        </div>
    </section>
