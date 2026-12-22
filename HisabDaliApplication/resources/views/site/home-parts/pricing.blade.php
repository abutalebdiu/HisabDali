{{-- Front page of the website: Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
    <section class="mx-auto max-w-6xl px-4 pt-16">
        <div class="rounded-3xl bg-gradient-to-br from-emerald-600 to-teal-700 px-6 py-10 text-white sm:px-12 lg:flex lg:items-center lg:justify-between lg:gap-10">
            <div class="max-w-2xl">
                <h2 class="text-2xl sm:text-3xl font-bold tracking-tight">{{ __('site.home.pricing_title') }}</h2>
                <p class="mt-2 text-emerald-50">{{ __('site.home.pricing_text') }}</p>
            </div>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row lg:mt-0 lg:shrink-0">
                <a href="{{ route('site.pricing') }}" class="inline-flex h-12 items-center justify-center whitespace-nowrap rounded-lg bg-white px-6 font-semibold text-emerald-800 shadow-sm hover:bg-emerald-50">{{ __('site.home.cta_pricing') }}</a>
                <a href="{{ route('register') }}" class="inline-flex h-12 items-center justify-center whitespace-nowrap gap-2 rounded-lg border border-white/60 px-6 font-medium text-white hover:bg-white/10">{{ __('site.home.cta_start') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
        </div>
    </section>
