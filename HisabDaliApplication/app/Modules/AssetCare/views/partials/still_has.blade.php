{{--
    M33.04 What somebody still has, for the page of an employee or a party,
    so that it is taken back before they leave:

        @include('asset_care::partials.still_has', ['partyId' => $party->getKey(), 'membershipId' => null])

    Shows nothing when they have nothing. Added by hand (batch 21).
--}}
@php
    use App\Modules\AssetCare\Support\Holders; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness;
    $stillHas = Access::allows('core.asset.holder.view') ? Holders::heldBy((string) CurrentBusiness::id(), $partyId ?? null, $membershipId ?? null) : collect();
@endphp
@if ($stillHas->isNotEmpty())
    <section class="card border-amber-300 bg-amber-50 text-sm text-amber-900" aria-labelledby="still-has-title">
        <h2 id="still-has-title" class="font-semibold">{{ __('asset_care.holders.still_has') }}</h2>
        <ul class="mt-1 list-disc ps-5">@foreach ($stillHas as $row)<li><a href="{{ route('panel.asset_holders.asset', $row->asset_id) }}" class="underline">{{ $row->asset->label() }}</a></li>@endforeach</ul>
        <p class="mt-1 text-xs">{{ __('asset_care.holders.still_has_help') }}</p>
    </section>
@endif
