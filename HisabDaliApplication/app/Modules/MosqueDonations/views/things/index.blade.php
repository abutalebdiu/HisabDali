{{-- M48.02 Gifts that are not money. Needs $rows, $words. Added by hand (batch 30). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('mosque_donations.things.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p></div>
        @allowed('community.mosque.donation.record')<a href="{{ route('panel.mosque_donations.things.create') }}" class="btn-primary">{{ __('mosque_donations.actions.thing') }}</a>@endallowed</div>
    @include('mosque_donations::partials.nav', ['at' => 'things'])
    <form method="GET" action="{{ route('panel.mosque_donations.things.index') }}" class="mb-3 flex gap-2" role="search"><input type="search" name="q" value="{{ $words }}" class="input sm:max-w-md" placeholder="{{ $w('search') }}" aria-label="{{ $w('search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ $words !== '' ? __('ui.no_match') : $w('none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $t)
            <li><a href="{{ route('panel.mosque_donations.things.show', $t) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span @class(['block text-base font-medium text-emerald-800', 'line-through' => $t->cancelled_at])>{{ $t->what }}@if ($t->how_much), {{ $t->how_much }}@endif</span><span class="block text-gray-600">{{ $t->party?->name ?? __('mosque_donations.a_donor') }}</span></span>
                <span class="shrink-0 text-right text-gray-600"><span class="block">{{ Display::date($t->got_on) }}</span><span class="block text-xs">{{ Display::digits($t->label()) }}</span></span></a></li>
        @endforeach</ul>
        <div class="mt-3">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
