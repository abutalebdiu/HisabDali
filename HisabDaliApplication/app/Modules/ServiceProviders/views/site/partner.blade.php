{{-- সেবাদাতা হিসেবে যোগ দিন / Join as a provider (/services/partner, M81.02). Needs $signedIn, $business (or null), $moduleOn, $minutes, $checks (words by the admin's rules), $monthly (paisa, 0 = none). Added by hand (batch 22). --}}
@php use App\Support\Display; $t = fn (string $key, array $v = []) => __('service_providers.partner.'.$key, $v); $main = 'inline-flex h-11 items-center justify-center rounded-xl bg-teal-600 px-6 text-sm font-semibold text-white hover:bg-teal-700'; @endphp
<x-layouts.market :title="$t('title')" active="services">
    <nav class="text-sm text-gray-500" aria-label="{{ __('market.breadcrumb') }}"><a href="{{ route('services.index') }}" class="hover:text-teal-700">{{ __('market.tabs.services') }}</a> › <span class="text-gray-800">{{ $t('title') }}</span></nav>
    <section class="mt-3 rounded-2xl border border-teal-200 bg-teal-50 p-5 sm:p-8">
        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ $t('title') }}</h1>
        <p class="mt-2 max-w-2xl text-gray-700">{{ $t('intro') }}</p>
        <div class="mt-5 flex flex-wrap gap-3">
            @if (! $signedIn)
                <a href="{{ route('register') }}" class="{{ $main }}">{{ $t('register') }}</a>
                <a href="{{ route('login') }}" class="inline-flex h-11 items-center justify-center rounded-xl border border-teal-600 bg-white px-6 text-sm font-semibold text-teal-700 hover:bg-teal-100">{{ $t('login') }}</a>
            @elseif ($moduleOn)
                <a href="{{ route('panel.service_provider.show', ['business' => $business->id]) }}" class="{{ $main }}">{{ $t('panel') }}</a>
            @elseif ($business !== null)
                <a href="{{ route('panel.modules.index', ['business' => $business->id]) }}" class="{{ $main }}">{{ $t('switch_on') }}</a>
            @else
                <a href="{{ route('register.setup') }}" class="{{ $main }}">{{ $t('business') }}</a>
            @endif
        </div>
    </section>
    <ol class="mt-6 space-y-3">
        @foreach ($t('steps') as $i => [$title, $text])
            <li class="flex gap-4 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-teal-600 font-bold text-white" aria-hidden="true">{{ Display::number($i + 1) }}</span>
                <div><h2 class="font-semibold text-gray-900">{{ $title }}</h2><p class="mt-1 text-sm text-gray-700">{{ strtr($text, [':minutes' => Display::number($minutes), ':checks' => $checks['checks'], ':skill' => $checks['skill']]) }}</p></div>
            </li>
        @endforeach
    </ol>
    <section class="mt-6 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold text-gray-900">{{ $t('rules_title') }}</h2>
        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-700">@foreach ($t('rules') as $key => $rule)@continue($key === 'free' && $monthly > 0)<li>{{ $rule }}</li>@endforeach @if ($monthly > 0)<li>{{ $t('monthly_fee', ['amount' => App\Modules\Ledger\Support\Money::show($monthly)]) }}</li>@endif</ul>
        <p class="mt-3 text-sm"><a href="{{ route('services.provider_terms') }}" class="font-medium text-teal-700 hover:underline">{{ $t('terms') }}</a></p>
    </section>
</x-layouts.market>
