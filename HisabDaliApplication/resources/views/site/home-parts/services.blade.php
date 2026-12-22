{{-- Front page of the website: Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
    <section id="services" class="mx-auto max-w-6xl px-4 py-16">
        @include('site.partials.section-head', ['eyebrow' => __('site.home.eyebrow_services'), 'title' => __('site.home.services_title'), 'text' => __('site.home.services_text')])
        <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (__('site.home.services') as $group)
                @include('site.partials.service-group', ['group' => $group])
            @endforeach
        </div>
    </section>
