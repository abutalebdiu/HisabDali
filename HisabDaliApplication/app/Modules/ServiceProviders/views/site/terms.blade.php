{{-- সেবাদাতার শর্ত / Terms for providers (/services/provider-terms, M81.10): plain words, a draft until a lawyer looked at them. Needs $version (Y-m-d). When the words change, move ProviderRules terms_version on. Added by hand (batch 23). --}}
@php $t = fn (string $key, array $v = []) => __('service_provider_checks.terms.'.$key, $v); @endphp
<x-layouts.market :title="$t('title')" active="services" :sample="false">
    <nav class="text-sm text-gray-500" aria-label="{{ __('market.breadcrumb') }}"><a href="{{ route('services.partner') }}" class="hover:text-teal-700">{{ __('service_providers.partner.title') }}</a> › <span class="text-gray-800">{{ $t('title') }}</span></nav>
    <article class="mt-3 max-w-3xl rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-8">
        <h1 class="text-2xl font-bold text-gray-900">{{ $t('title') }}</h1>
        <p class="mt-1 text-sm text-gray-500">{{ $t('version', ['date' => App\Support\Display::date(Carbon\CarbonImmutable::parse($version))]) }}</p>
        <p class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $t('draft') }}</p>
        @foreach ($t('parts') as [$heading, $lines])
            <h2 class="mt-6 text-lg font-bold text-gray-900">{{ $heading }}</h2>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-gray-700">@foreach ($lines as $line)<li>{{ $line }}</li>@endforeach</ul>
        @endforeach
    </article>
</x-layouts.market>
