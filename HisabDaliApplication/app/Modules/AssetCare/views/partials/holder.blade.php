{{--
    M33.04 Who has one asset now, for the page of an asset or a vehicle:

        @include('asset_care::partials.holder', ['asset' => $asset])

    Shows nothing when the asset is never in somebody's care by its type or
    the person may not see it. Added by hand (batch 21).
--}}
@php
    use App\Modules\AssetCare\Support\AssetCareSettings; use App\Modules\AssetCare\Support\Holders; use App\Support\Access\Access;
    $holderSees = isset($asset) && $asset && AssetCareSettings::takesHolder($asset) && Access::allows('core.asset.holder.view');
    $holderNow = $holderSees ? Holders::current($asset) : null;
    $holderMay = $holderSees && $asset->isActive() && Access::allows('core.asset.holder.manage');
@endphp
@if ($holderSees)
    <section class="card text-sm" aria-labelledby="holder-{{ $asset->getKey() }}">
        <h2 id="holder-{{ $asset->getKey() }}" class="font-semibold">{{ __('asset_care.fields.current') }}</h2>
        @if ($holderNow)
            <p class="mt-1"><a href="{{ route('panel.asset_holders.person', $holderNow->personKey()) }}" class="font-medium hover:underline">{{ $holderNow->personName() }}</a><span class="block text-xs text-gray-500">{{ __('asset_care.holders.'.($holderNow->from_at->isFuture() ? 'from_later' : 'since'), ['time' => Holders::time($holderNow->from_at)]) }}</span></p>
        @else<p class="mt-1 text-gray-500">{{ __('asset_care.holders.nobody') }}</p>@endif
        <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
            @if ($holderMay)<a href="{{ route('panel.asset_holders.create', ['asset' => $asset->getKey()]) }}" class="btn-link !px-0">{{ __('asset_care.holders.'.($holderNow ? 'hand_over' : 'give')) }}</a>@if ($holderNow)<a href="{{ route('panel.asset_holders.back_form', $holderNow) }}" class="btn-link !px-0">{{ __('asset_care.holders.take_back') }}</a>@endif @endif
            <a href="{{ route('panel.asset_holders.asset', $asset) }}" class="btn-link !px-0">{{ __('asset_care.holders.history') }}</a>
        </p>
    </section>
@endif
