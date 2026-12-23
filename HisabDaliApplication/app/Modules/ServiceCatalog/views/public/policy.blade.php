{{-- PG-P সেবার নিয়ম / Rules, warranty and cancelling of service booking (/services/policy, M81): only what is true now. Needs $rules. Added by hand (batch 22). --}}
@php
    use App\Support\Display;
    $values = array_combine(array_map(fn (string $k) => ':'.$k, array_keys($rules)), array_map(Display::number(...), array_values($rules)));
    $say = fn (string $line) => strtr($line, $values);
@endphp
<x-layouts.market :title="__('services_public.policy.title')" active="services">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500" aria-label="{{ __('market.breadcrumb') }}"><a href="{{ route('services.index') }}" class="hover:text-teal-700">{{ __('market.tabs.services') }}</a> › <span class="text-gray-800">{{ __('services_public.policy.title') }}</span></nav>
        <h1 class="mt-2 text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('services_public.policy.title') }}</h1>
        <p class="mt-2 text-gray-700">{{ __('services_public.policy.intro') }}</p>
        @foreach (__('services_public.policy.parts') as $part)
            <section class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ $part['title'] }}</h2>
                <ul class="mt-2 space-y-2 text-sm text-gray-700">@foreach ($part['lines'] as $line)<li class="flex gap-2"><span class="text-teal-600" aria-hidden="true">•</span><span>{{ $say($line) }}</span></li>@endforeach</ul>
            </section>
        @endforeach
        <p class="mt-5 text-sm text-gray-700">{{ __('services_public.policy.trouble') }} <a href="{{ route('site.contact') }}" class="font-medium text-teal-700 hover:underline">{{ __('site.contact.title') }}</a></p>
    </div>
</x-layouts.market>
