{{-- Front page of the shop: sell with us. Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
    <section class="mt-10 flex flex-col items-start justify-between rounded-3xl bg-gray-900 p-6 text-white sm:flex-row sm:items-center sm:p-8">
        <div class="min-w-0 flex-1 sm:mr-6">
            <h2 class="text-xl font-bold">{{ __('site.sell.title') }}</h2>
            <p class="mt-1 text-sm text-gray-300">{{ __('site.sell.what_text') }}</p>
        </div>
        <a href="{{ route('site.sell') }}" class="btn-primary mt-4 h-11 justify-center px-5 sm:mt-0">{{ __('site.sell.start') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
    </section>
