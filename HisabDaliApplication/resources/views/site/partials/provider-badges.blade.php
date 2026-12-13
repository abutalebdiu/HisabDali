@php use App\Support\Display; @endphp
{{-- Rating, jobs done, verified and police clearance for one provider (M81.10, M81.12). --}}
<span class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-600">
    <span class="font-semibold text-amber-600">★ {{ Display::number(number_format($provider['rating'], 1)) }}</span>
    <span>{{ __('market.services.reviews', ['count' => Display::number($provider['reviews'])]) }}</span>
    <span>{{ __('market.services.jobs', ['count' => Display::number($provider['jobs'])]) }}</span>
    @if ($provider['verified'])<span class="rounded-full bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700">✔ {{ __('market.services.verified') }}</span>@else<span class="rounded-full bg-gray-100 px-2 py-0.5 font-medium text-gray-600">{{ __('market.services.not_verified') }}</span>@endif
    @if ($provider['police'])<span class="rounded-full bg-sky-50 px-2 py-0.5 font-medium text-sky-700">🛡 {{ __('market.services.police') }}</span>@endif
</span>
