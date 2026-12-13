{{-- Page not found, in the website layout with links to the main pages. --}}
<x-layouts.site :title="__('site.not_found.title')">
    <section class="mx-auto max-w-3xl px-4 py-20 text-center">
        <p class="text-7xl font-bold tracking-tight text-emerald-600">{{ \App\Support\Display::digits('404') }}</p>
        <h1 class="mt-4 text-3xl font-bold text-gray-900">{{ __('site.not_found.title') }}</h1>
        <p class="mx-auto mt-3 max-w-xl text-gray-600">{{ __('site.not_found.text') }}</p>
        <div class="mt-8 flex justify-center"><a href="{{ route('home') }}" class="btn-primary h-12 justify-center px-6">{{ __('site.not_found.home') }}</a></div>
        <div class="mt-10 grid gap-3 sm:grid-cols-4">
            @foreach (['site.features' => 'site.nav.features', 'site.types' => 'site.types.title', 'site.pricing' => 'site.nav.pricing', 'shop.index' => 'site.nav.shop'] as $r => $label)
                <a href="{{ route($r) }}" class="rounded-xl border border-gray-200 bg-white p-4 text-sm font-medium text-gray-800 shadow-sm hover:border-emerald-400 hover:text-emerald-700">{{ __($label) }}</a>
            @endforeach
        </div>
    </section>
</x-layouts.site>
