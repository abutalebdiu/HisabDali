{{-- M16.05 The rules of bargaining (/admin/price_offers/settings). Needs $settings, $defaults, $counts (state => offers of 30 days). Added by hand (batch 17). --}}
@php use App\Modules\PriceOffers\Support\PriceOfferSettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); $fields = __('price_offer.settings.fields'); @endphp
<x-layouts.admin :title="__('price_offer.settings.title')">
    <h1 class="text-xl font-semibold">{{ __('price_offer.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('price_offer.settings.intro') }}</p>
    <dl class="mb-4 grid max-w-3xl grid-cols-2 gap-3 sm:grid-cols-3">
        @foreach (__('price_offer.states') as $state => $label)
            <div class="card"><dt class="text-sm text-gray-600">{{ $label }}</dt><dd class="text-xl font-semibold">{{ Display::number((int) ($counts[$state] ?? 0)) }}</dd></div>
        @endforeach
    </dl>
    <form method="POST" action="{{ route('admin.price_offers.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        <div class="sm:col-span-2"><x-form.checkbox name="enabled" :label="$fields['enabled']" :checked="$settings['enabled']" :disabled="! $may" /></div>
        @foreach (array_keys(PriceOfferSettings::RANGES) as $key)
            <x-form.number :name="$key" :label="$fields[$key]" :value="$settings[$key]" :decimals="0" :help="__('price_offer.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('complaint.settings.only_super') }}</p>@endif</div>
    </form>
</x-layouts.admin>
