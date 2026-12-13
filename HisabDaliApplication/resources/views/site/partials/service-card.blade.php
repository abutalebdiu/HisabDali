@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\SampleServices as S; $from = S::fromPrice($service['slug']); @endphp
{{-- One bookable service (M81.01): icon, name, "from" price across providers, time and warranty. --}}
<a href="{{ route('services.show', $service['slug']) }}" class="group flex flex-col rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition hover:border-teal-300 hover:shadow-md">
    <span class="grid h-12 w-12 place-items-center rounded-xl bg-teal-50 text-2xl" aria-hidden="true">{{ $service['icon'] }}</span>
    <span class="mt-3 font-semibold text-gray-900 group-hover:text-teal-700">{{ C::t($service['name']) }}</span>
    <span class="mt-1 text-sm font-semibold text-teal-700">
        @if ($service['price_type'] === 'visit_quote' || $from === 0){{ __('market.services.quote_after_visit') }}@else{{ __('market.ads.price_from', ['amount' => '৳'.Display::number(number_format($from))]) }}@endif
    </span>
    <span class="mt-auto flex flex-wrap gap-x-3 gap-y-1 pt-2 text-xs text-gray-500">
        <span class="inline-flex items-center gap-1">@include('site.partials.icon', ['name' => 'clock', 'class' => 'h-3.5 w-3.5']) {{ __('market.services.minutes', ['count' => Display::number($service['minutes'])]) }}</span>
        @if ($service['warranty'] > 0)<span class="inline-flex items-center gap-1">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-3.5 w-3.5']) {{ __('market.services.warranty_days', ['days' => Display::number($service['warranty'])]) }}</span>@endif
    </span>
</a>
