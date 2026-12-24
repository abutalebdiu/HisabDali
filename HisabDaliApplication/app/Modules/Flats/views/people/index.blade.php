{{-- M50.01 Owners and tenants (/panel/flats/people). Needs what FlatPeopleController::index gives. Added by hand (batch 31). --}}
@php use App\Modules\CommunityPeople\Support\PeopleList; use App\Support\Display; $with = array_filter(['q' => $words, 'kind' => $kind]); @endphp
<x-layouts.panel :title="__('flats.people.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('flats.people.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('flats.people.help') }}</p>
    @include('flats::partials.nav', ['at' => 'people'])
    <form method="GET" action="{{ route('panel.flats.people') }}" class="mb-3 flex gap-2" role="search">@if ($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endif<input type="search" name="q" value="{{ $words }}" placeholder="{{ __('flats.people.'.($mobiles ? 'search' : 'search_plain')) }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    <p class="mb-3 flex gap-2 overflow-x-auto pb-1 text-sm">@foreach (['' => __('flats.people.all')] + __('flats.people.kinds') as $key => $name)<a href="{{ route('panel.flats.people', array_filter(['q' => $words, 'kind' => $key])) }}" @class(['shrink-0 rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => (string) $kind === (string) $key, 'border-gray-200' => (string) $kind !== (string) $key])>{{ $name }}</a>@endforeach</p>
    @if ($found === 0)<p class="card max-w-3xl text-gray-600">{{ $words !== '' || $kind ? __('ui.no_match') : __('flats.people.none') }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($people as $r)
            <li class="flex items-center gap-3 px-4 py-3"><a href="{{ route('panel.flats.show', $r->flat) }}" class="w-20 shrink-0 text-base font-semibold text-emerald-800">{{ $r->flat->label() }}</a>
                <span class="min-w-0 flex-1"><span class="block text-base">{{ $r->party->name }}</span><span class="block text-gray-600">{{ $r->row->kindLabel() }}@if ($r->from) · {{ __('flats.show.from', ['date' => Display::date($r->from)]) }}@endif @if ($r->sms_ok) · {{ __('flats.people.sms_yes') }}@endif</span></span>
                @if ($mobiles && $r->party->mobile)<a href="tel:{{ $r->party->mobile }}" class="shrink-0 underline">{{ PeopleList::mobile($r->party->mobile) }}</a>@endif</li>
        @endforeach</ul>
        <p class="mt-2 text-sm text-gray-600">{{ __('flats.people.count', ['n' => Display::number($found)]) }}</p><div class="mt-3">{{ $people->links() }}</div>
        <p class="mt-3 flex flex-wrap gap-2"><a href="{{ route('panel.flats.people.print', $with) }}" class="btn-secondary">{{ __('flats.people.paper') }}</a>@if ($mobiles)<a href="{{ route('panel.flats.people.print', $with + ['mobiles' => 1]) }}" class="btn-secondary">{{ __('flats.people.paper_mobiles') }}</a>@endif @if ($excel)<a href="{{ route('panel.flats.people.print', $with + ['export' => 'xlsx']) }}" class="btn-secondary">{{ __('flats.people.excel') }}</a>@if ($mobiles)<a href="{{ route('panel.flats.people.print', $with + ['export' => 'xlsx', 'mobiles' => 1]) }}" class="btn-secondary">{{ __('flats.people.excel_mobiles') }}</a>@endif @endif</p>
    @endif
</x-layouts.panel>
