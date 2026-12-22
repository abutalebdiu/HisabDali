{{-- M33.03 What the meters of an asset show now. Needs $meters (of Readings). Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Support\Words; use App\Support\Display; use Illuminate\Support\Carbon; @endphp
@forelse ($meters as $kind => $meter)
    <p class="text-sm"><span class="font-medium">{{ __('asset_care.reading.now', ['value' => Words::run($meter['value'], $kind), 'day' => Display::date(Carbon::parse($meter['on']))]) }}</span>@if ($meter['a_day'] !== null)<span class="block text-xs text-gray-500">{{ __('asset_care.reading.a_day', ['value' => Words::run(round($meter['a_day'], 1), $kind)]) }}</span>@endif</p>
@empty
    <p class="text-sm text-gray-500">{{ __('asset_care.reading.none') }}</p>
@endforelse
