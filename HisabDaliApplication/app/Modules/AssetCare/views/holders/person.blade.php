{{-- M33.04 What one person has and had (/panel/asset_holders/person/...). Needs $name, $party, $key, $now, $past. Added by hand (batch 21). --}}
<x-layouts.panel :title="$name">
    <a href="{{ route('panel.asset_holders.index') }}" class="btn-link !px-0">← {{ __('asset_care.holders.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $name }}</h1>@if ($party) @allowed('core.party.party.view')<a href="{{ route('panel.parties.show', $party) }}" class="btn-link !px-0">{{ __('asset_care.holders.party_page') }}</a>@endallowed @endif</div>
        @allowed('core.asset.holder.manage')<a href="{{ route('panel.asset_holders.create', ['person' => $key]) }}" class="btn-primary">{{ __('asset_care.holders.give') }}</a>@endallowed
    </div>
    <div class="max-w-3xl space-y-4">
        <section class="card" aria-labelledby="now-title"><h2 id="now-title" class="font-semibold">{{ __('asset_care.holders.person_now') }}</h2>
            @if ($now->isEmpty())<p class="mt-1 text-sm text-gray-500">{{ __('asset_care.holders.person_none') }}</p>
            @else<ul class="divide-y divide-gray-100">@foreach ($now as $row) @include('asset_care::holders._row', ['of' => 'person']) @endforeach</ul>@endif</section>
        <section class="card" aria-labelledby="past-title"><h2 id="past-title" class="font-semibold">{{ __('asset_care.holders.person_past') }}</h2>
            @if ($past->isEmpty())<p class="mt-1 text-sm text-gray-500">{{ __('asset_care.holders.no_history') }}</p>
            @else<ul class="divide-y divide-gray-100">@foreach ($past as $row) @include('asset_care::holders._row', ['of' => 'person']) @endforeach</ul>{{ $past->links() }}@endif</section>
    </div>
</x-layouts.panel>
