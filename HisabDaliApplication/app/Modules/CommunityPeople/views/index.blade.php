{{-- M48.01 Members or donors: search, now and before, cards that read on a phone. Needs $house (mosque, club), $kind, $to, $people, $beside, $former, $words, $counts, $unnumbered, $mobiles, $may. Added by hand (batch 29). --}}
@php use App\Modules\CommunityPeople\Support\PeopleList; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('community_people.titles.'.$kind)">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('community_people.titles.'.$kind) }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __($house === 'club' ? 'club_people.intro.'.$kind : 'community_people.intro.'.$kind) }}</p></div>
        @if ($may)<div class="flex flex-wrap gap-2"><a href="{{ $to('create') }}" class="btn-primary">+ {{ __('community_people.new.'.$kind) }}</a><a href="{{ $to('many') }}" class="btn-secondary">{{ __('community_people.actions.many') }}</a>@if ($mobiles)<a href="{{ $to('pick') }}" class="btn-secondary">{{ __('community_people.actions.pick') }}</a>@endif</div>@endif
    </div>
    @include('community_people::partials.nav', ['at' => $kind.'s'])
    @if ($unnumbered > 0 && $may)
        <form method="POST" action="{{ $to('numbers') }}" class="mb-3 flex flex-wrap items-center gap-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">@csrf<span>{{ __('community_people.unnumbered', ['n' => Display::number($unnumbered)]) }}</span><button type="submit" class="btn-secondary">{{ __('community_people.give_numbers') }}</button></form>
    @endif
    @if ($counts['now'] + $counts['former'] === 0)
        <p class="card text-gray-600">{{ __('community_people.none.'.$kind) }}</p>
    @else
        <form method="GET" action="{{ $to('index') }}" class="mb-3 flex gap-2" role="search">@if ($former)<input type="hidden" name="show" value="former">@endif
            <input type="search" name="q" value="{{ $words }}" class="input sm:max-w-md" placeholder="{{ __('community_people.search.'.$kind) }}" aria-label="{{ __('community_people.search.'.$kind) }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
        <p class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">@foreach (['now' => null, 'former' => 'former'] as $tab => $show)<a href="{{ $to('index', array_filter(['show' => $show, 'q' => $words])) }}" @class(['underline', 'font-semibold no-underline' => $former === ($show !== null)])>{{ __('community_people.tabs.'.$tab) }} ({{ Display::number($counts[$tab]) }})</a>@endforeach</p>
        @if ($people->isEmpty())<p class="card text-gray-600">{{ $words !== '' ? __('ui.no_match') : __('community_people.none_former') }}</p>
        @else
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">
                @foreach ($people as $party)
                    @php $row = $beside->get((string) $party->getKey()); $until = $row?->{$kind.'_until'}; @endphp
                    <li><a href="{{ $to('show', $party) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                        <span class="min-w-0"><span class="block text-base font-medium text-emerald-800">{{ $party->name }}</span>
                            <span class="block text-gray-600">{{ implode(' · ', array_filter([$party->village, $mobiles ? PeopleList::mobile($party->mobile) : null])) }}</span></span>
                        <span class="shrink-0 text-right text-xs text-gray-700">
                            @if ($kind === 'member')<span class="block text-sm font-semibold">{{ $row?->number ? Display::number($row->number) : __('community_people.no_number') }}</span>@endif
                            @if ($until)<span class="block">{{ __('community_people.until', ['date' => Display::date($until)]) }}</span>@elseif ($row?->{$kind.'_since'})<span class="block">{{ __('community_people.since', ['date' => Display::date($row->{$kind.'_since'})]) }}</span>@endif
                            @if ($kind === 'member' && $row?->member_kind)<span class="block">{{ $row->kindLabel() }}</span>@endif
                            @if ($kind === 'donor' && $row?->donor_country)<span class="block">{{ $row->donor_country }}</span>@endif
                            @if ($kind === 'donor' && $row?->show_name)<span class="block text-emerald-800">{{ __('community_people.may_show') }}</span>@endif
                        </span></a></li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $people->links() }}</div>
        @endif
        @if ($counts['now'] > 0)
            @php $export = Access::allows('core.report.report.export'); @endphp
            <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                <a href="{{ $to('print') }}" class="underline">{{ __('community_people.actions.print') }}</a>
                @if ($mobiles)<a href="{{ $to('print', ['mobiles' => 1]) }}" class="underline">{{ __('community_people.actions.print_mobiles') }}</a>@endif
                @if ($export)<a href="{{ $to('print', ['export' => 'xlsx']) }}" class="underline">{{ __('community_people.actions.excel') }}</a>@if ($mobiles)<a href="{{ $to('print', ['export' => 'xlsx', 'mobiles' => 1]) }}" class="underline">{{ __('community_people.actions.excel_mobiles') }}</a>@endif @endif
            </p>
        @endif
    @endif
    @if ($house === 'club')<p class="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-sm">@if ($kind === 'member')<a href="{{ route('panel.club_dues.index') }}" class="underline">{{ __('club_people.dues.title') }}</a>@endif @allowed('community.club.gift.view')<a href="{{ route('panel.club_gifts.index') }}" class="underline">{{ __('club_gifts.title') }}</a>@endallowed</p>
    @else @allowed('community.mosque.donation.view')<p class="mt-4 text-sm"><a href="{{ route('panel.mosque_donations.index') }}" class="underline">{{ __('mosque_donations.title') }}</a></p>@endallowed @endif
</x-layouts.panel>
