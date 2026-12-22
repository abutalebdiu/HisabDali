{{-- M19.04 Where the courier has the goods, on the buyer's order page and the public status page. Needs $part. Added by hand (batch 17). --}}
@php $parcel = $part->carrier_kind === 'courier' ? \App\Modules\Couriers\Support\Parcels::of($part) : null; @endphp
@if ($parcel !== null && $parcel->given_at !== null)
    <div class="mt-4 rounded-xl bg-sky-50 px-4 py-3">
        <p class="mb-2 text-sm"><span class="font-medium text-gray-900">{{ $parcel->courier->label() }}</span>@if ($parcel->shownNo()) · <span class="font-mono">{{ $parcel->shownNo() }}</span>@endif
            @if ($parcel->trackUrl()) · <a href="{{ $parcel->trackUrl() }}" target="_blank" rel="noopener noreferrer nofollow" class="font-medium text-emerald-700 underline">{{ __('parcel.follow_there') }}</a>@endif</p>
        @include('couriers::partials.steps', ['parcel' => $parcel, 'side' => 'buyer'])
    </div>
@endif
