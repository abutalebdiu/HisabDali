{{-- M40.03 Whose the buses are and what the others are owed (/panel/bus_owners). Needs $buses, $terms (by bus), $owners, $last, $today. Added by hand (batch 26). --}}
@php use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; @endphp
<x-layouts.panel :title="__('bus_shares.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('bus_shares.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('bus_shares.intro') }}</p>
    @include('city_bus::partials.nav', ['at' => 'owners'])
    <section class="mb-6" aria-labelledby="owners-title">
        <h2 id="owners-title" class="mb-2 font-semibold">{{ __('bus_shares.owners') }}</h2>
        @if ($owners->isEmpty())<p class="card text-gray-600">{{ __('bus_shares.no_owners') }}</p>
        @else<ul class="card divide-y divide-gray-100 !py-1 text-sm">@foreach ($owners as $o)<li><a href="{{ route('panel.bus_owners.show', $o->party) }}" class="flex items-center justify-between gap-3 py-3 hover:underline"><span class="font-medium">{{ $o->party->name }}</span><span>@include('city_bus::owners._owed', ['paisa' => $o->owed])</span></a></li>@endforeach</ul>@endif
    </section>
    <section aria-labelledby="buses-title">
        <h2 id="buses-title" class="mb-2 font-semibold">{{ __('bus_shares.buses') }}</h2>
        @if ($buses->isEmpty())<p class="card text-gray-600">{{ __('city_bus.no_bus') }}</p>
        @else
            <ul class="grid gap-3 md:grid-cols-2">
                @foreach ($buses as $bus)
                    @php $of = $terms->get((string) $bus->getKey(), collect()); $now = $of->first(fn ($t) => $t->from_on->toDateString() <= $today) ?? $of->last(); @endphp
                    <li class="card !p-4">
                        <p class="font-semibold">{{ Vehicles::label($bus) }}</p>
                        @if ($now)<p class="mb-1 text-xs text-gray-500">{{ __('bus_shares.since', ['day' => Display::date($now->from_on)]) }} · {{ isset($last[(string) $bus->getKey()]) ? __('bus_shares.last_shared', ['day' => Display::date($last[(string) $bus->getKey()])]) : __('bus_shares.never_shared') }}</p>@include('city_bus::owners._shares', ['terms' => $now])
                        @else<p class="mt-1 text-sm text-gray-600">{{ __('bus_shares.no_terms') }}</p>@endif
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if ($now)<a href="{{ route('panel.bus_shares.preview', $bus) }}" class="btn-primary">{{ __('bus_shares.share_now') }}</a>@endif
                            @allowed('transport.city_bus.share.manage')<a href="{{ route('panel.bus_owners.terms', $bus) }}" class="btn-secondary">{{ __('bus_shares.set_terms') }}</a>@endallowed
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.panel>
