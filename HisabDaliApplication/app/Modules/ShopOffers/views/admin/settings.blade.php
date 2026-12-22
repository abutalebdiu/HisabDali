{{-- M21 The rules of offers and coupons (/admin/promotions/settings). Needs $settings, $defaults. Added by hand (batch 18). --}}
@php use App\Modules\ShopOffers\Support\PromotionSettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); $fields = __('shop_offer.settings.fields'); @endphp
<x-layouts.admin :title="__('shop_offer.settings.title')">
    <h1 class="mb-4 text-xl font-semibold">{{ __('shop_offer.settings.title') }}</h1>
    @include('shop_offers::admin.tabs', ['here' => 'settings'])
    <form method="POST" action="{{ route('admin.promotions.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        @foreach (PromotionSettings::SWITCHES as $key)
            <div class="sm:col-span-2"><x-form.checkbox :name="$key" :label="$fields[$key]" :checked="$settings[$key]" :help="$key === 'platform_coupons_on' ? __('shop_offer.settings.own_help') : null" :disabled="! $may" /></div>
        @endforeach
        @foreach (array_keys(PromotionSettings::RANGES) as $key)
            <x-form.number :name="$key" :label="$fields[$key]" :value="$settings[$key]" :decimals="0" :help="__('shop_offer.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('complaint.settings.only_super') }}</p>@endif</div>
    </form>
</x-layouts.admin>
