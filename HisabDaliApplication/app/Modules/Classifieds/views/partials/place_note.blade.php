{{-- M80.04 Which place the list shows, and the way to the whole country. Needs $filters, $all (address of the same list for the whole country), $found and $everywhere (how many there, or null). Added by hand (batch 20). --}}
@php use App\Support\Display; @endphp
@if ($filters->placeLabel() !== null)
    <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl bg-violet-50 px-4 py-2 text-sm text-violet-900">
        <span class="flex items-center gap-1">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-4 w-4 shrink-0']) {{ __('ads_public.place.here', ['place' => $filters->placeLabel()]) }}@if (! $filters->picked) <span class="text-violet-700">({{ __('ads_public.place.own') }})</span>@endif</span>
        <a href="{{ $all }}" class="font-medium underline">{{ __('ads_public.place.see_all') }}</a>
        @if (($everywhere ?? null) !== null && $everywhere > $found)<span>{{ __('ads_public.place.more', ['count' => Display::number($everywhere)]) }}</span>@endif
    </p>
@endif
