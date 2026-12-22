{{-- M80.05, M80.08 নিরাপদে কেনাবেচা (/ads/safety): the lines beside every ad and talk, and more by kind of thing. Added by hand (batch 20). --}}
<x-layouts.market :title="__('ads_public.safety.title')" active="ads" :sample="false">
    @push('head')
        <meta name="description" content="{{ __('ads_public.safety.tips.0') }}">
        <link rel="canonical" href="{{ route('ads.safety') }}">
    @endpush
    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('ads_public.safety.title') }}</h1>
        <p class="mt-2 text-gray-700">{{ __('ads_public.safety.intro') }}</p>
        <ol class="mt-5 list-decimal space-y-2 rounded-2xl border border-amber-200 bg-amber-50 p-5 pl-10 font-medium text-amber-900">
            @foreach (__('ads_public.safety.tips') as $tip)<li>{{ $tip }}</li>@endforeach
        </ol>
        @foreach (__('ads_public.safety.parts') as [$title, $lines])
            <section class="mt-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ $title }}</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-gray-700">@foreach ($lines as $line)<li>{{ $line }}</li>@endforeach</ul>
            </section>
        @endforeach
        <section class="mt-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 class="font-semibold text-gray-900">{{ __('ads_public.safety.help_title') }}</h2>
            <p class="mt-2 text-gray-700">{{ __('ads_public.safety.help') }}</p>
            <div class="mt-4 flex flex-wrap gap-3">
                <a href="{{ route('site.contact') }}" class="btn-primary h-11">{{ __('ads_public.safety.contact') }}</a>
                <a href="{{ route('ads.rules') }}" class="btn-secondary h-11">{{ __('ads_public.safety.rules') }}</a>
            </div>
        </section>
    </div>
</x-layouts.market>
