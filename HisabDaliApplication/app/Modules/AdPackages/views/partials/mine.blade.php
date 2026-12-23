{{-- M80.12 Among one's own ads: packages for a shop, while they are sold and only for who owns a business. Added by hand (batch 22). --}}
@if (\App\Modules\Classifieds\Support\AdSettings::get('packages_on') && \App\Modules\Classifieds\Support\AdCheck::businesses(auth()->user())->isNotEmpty())
    <p class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-950">{{ __('ad_package.mine') }} <a href="{{ route('panel.ad_package.index') }}" class="font-semibold underline">{{ __('ad_package.see') }}</a></p>
@endif
