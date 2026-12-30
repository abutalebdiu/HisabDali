{{-- Front page of the website: Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). There is no app yet, so nothing to download: the button opens the sign-up. --}}
    <section class="mx-auto max-w-6xl px-4 py-16">
        <div class="flex flex-col gap-6 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:flex-row sm:items-center sm:p-8">
            @include('site.partials.icon-tile', ['emoji' => '📱', 'size' => 'h-14 w-14'])
            <div class="sm:flex-1">
                <h2 class="text-xl font-bold text-gray-900">{{ __('site.home.app_title') }}</h2>
                <p class="mt-1 text-gray-600">{{ __('site.home.app_text') }}</p>
            </div>
            <a href="{{ route('register') }}" class="btn-primary h-12 justify-center px-6 text-base sm:shrink-0">{{ __('site.home.app_button') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
        </div>
    </section>
