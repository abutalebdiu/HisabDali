{{-- M29.01 The rules of collecting prices. Needs $settings, $service (is there one). Added by hand (batch 25). --}}
@php
    use App\Modules\MarketPrices\Support\PriceSettings; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.market_price.update');
    $groups = ['people' => ['reports_on', 'daily_max', 'back_days', 'markets_max'], 'checking' => ['far_low', 'far_high', 'far_days', 'agree_people', 'agree_percent', 'agree_days', 'refused_max', 'refused_days'], 'showing' => ['lookback_days', 'window_days', 'forget_months'], 'service' => ['service_on']];
@endphp
<x-layouts.admin :title="__('market_prices.settings_title')">
    @include('market_prices::partials.nav', ['active' => 'settings'])
    <h1 class="mb-4 text-xl font-semibold">{{ __('market_prices.settings_title') }}</h1>
    <form method="POST" action="{{ route('admin.market_prices.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        @foreach ($groups as $group => $keys)
            <section class="card">
                <h2 class="font-semibold">{{ __('market_prices.settings_groups.'.$group.'.title') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('market_prices.settings_groups.'.$group.'.text') }}</p>
                @if ($group === 'service' && ! $service)<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('market_prices.errors.no_service') }}</p>@endif
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    @foreach ($keys as $key)
                        @if (in_array($key, PriceSettings::SWITCHES, true))
                            <x-form.checkbox :name="$key" :label="__('market_prices.settings.'.$key)" :checked="(bool) $settings[$key]" :disabled="! $may" />
                        @else
                            <x-form.number :name="$key" :label="__('market_prices.settings.'.$key)" :value="$settings[$key]" :decimals="0" :help="__('market_prices.starts_at', ['value' => Display::number(PriceSettings::DEFAULTS[$key])])" :disabled="! $may" required />
                        @endif
                    @endforeach
                </div>
            </section>
        @endforeach
        @if ($may)<button type="submit" class="btn-primary">{{ __('ui.save') }}</button>@endif
    </form>
</x-layouts.admin>
