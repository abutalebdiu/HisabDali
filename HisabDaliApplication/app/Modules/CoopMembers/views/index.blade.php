{{-- M49.01 Members of an association: search, group, now and before, cards that read on a phone. Needs what CoopMemberController::index gives. Added by hand (batch 30). --}}
@php use App\Modules\CommunityPeople\Support\PeopleList; use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('community_people.'.$k, $v); @endphp
<x-layouts.panel :title="__('coop_members.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('coop_members.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('coop_members.intro') }}</p></div>
        @if ($may)<div class="flex flex-wrap gap-2"><a href="{{ route('panel.coop_members.create') }}" class="btn-primary">+ {{ __('coop_members.new') }}</a><a href="{{ route('panel.coop_members.many') }}" class="btn-secondary">{{ $w('actions.many') }}</a>@if ($mobiles)<a href="{{ route('panel.coop_members.pick') }}" class="btn-secondary">{{ $w('actions.pick') }}</a>@endif</div>@endif
    </div>
    @include('coop_members::partials.nav', ['at' => 'members'])
    @if ($kind === null)@allowed('community.association.share.manage')<p class="mb-3 flex flex-wrap items-center gap-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><span>{{ __('coop_members.kind_ask') }}</span><a href="{{ route('panel.coop_members.settings') }}" class="btn-secondary">{{ __('coop_members.kind_button') }}</a></p>@endallowed @endif
    @if ($unnumbered > 0 && $may)
        <form method="POST" action="{{ route('panel.coop_members.numbers') }}" class="mb-3 flex flex-wrap items-center gap-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">@csrf<span>{{ $w('unnumbered', ['n' => Display::number($unnumbered)]) }}</span><button type="submit" class="btn-secondary">{{ $w('give_numbers') }}</button></form>
    @endif
    @if ($counts['now'] + $counts['former'] === 0)
        <p class="card text-gray-600">{{ $w('none.member') }}</p>
    @else
        <form method="GET" action="{{ route('panel.coop_members.index') }}" class="mb-3 flex flex-wrap gap-2" role="search">@if ($former)<input type="hidden" name="show" value="former">@endif
            <input type="search" name="q" value="{{ $words }}" class="input min-w-0 flex-1 sm:max-w-md" placeholder="{{ $w('search.member') }}" aria-label="{{ $w('search.member') }}">
            @if ($groups !== [])<select name="group" class="input w-auto" aria-label="{{ __('coop_members.fields.group_id') }}"><option value="">{{ __('coop_members.all_groups') }}</option>@foreach ($groups as $id => $name)<option value="{{ $id }}" @selected($id === $group)>{{ $name }}</option>@endforeach</select>@endif
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
        <p class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">@foreach (['now' => null, 'former' => 'former'] as $tab => $show)<a href="{{ route('panel.coop_members.index', array_filter(['show' => $show, 'q' => $words, 'group' => $group])) }}" @class(['underline', 'font-semibold no-underline' => $former === ($show !== null)])>{{ $w('tabs.'.$tab) }} ({{ Display::number($counts[$tab]) }})</a>@endforeach</p>
        @if ($people->isEmpty())<p class="card text-gray-600">{{ $words !== '' || $group !== null ? __('ui.no_match') : $w('none_former') }}</p>
        @else
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">
                @foreach ($people as $party)
                    @php $n = $shares[(string) $party->getKey()]['count']; @endphp
                    <li><a href="{{ route('panel.coop_members.show', $party) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                        <span class="min-w-0"><span class="block text-base font-medium text-emerald-800">{{ $party->name }}</span>
                            <span class="block text-gray-600">{{ implode(' · ', array_filter([$groups[(string) $party->member_group_id] ?? null, $party->village, $mobiles ? PeopleList::mobile($party->mobile) : null])) }}</span></span>
                        <span class="shrink-0 text-right text-xs text-gray-700"><span class="block text-sm font-semibold">{{ $party->member_number ? Display::number($party->member_number) : $w('no_number') }}</span>@if ($n > 0)<span class="block">{{ __('coop_members.shares_n', ['n' => Display::number($n)]) }}</span>@endif</span></a></li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $people->links() }}</div>
        @endif
        @if ($counts['now'] > 0)
            @php $export = Access::allows('core.report.report.export'); @endphp
            <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                <a href="{{ route('panel.coop_members.print') }}" class="underline">{{ $w('actions.print') }}</a>
                @if ($mobiles)<a href="{{ route('panel.coop_members.print', ['mobiles' => 1]) }}" class="underline">{{ $w('actions.print_mobiles') }}</a>@endif
                @if ($export)<a href="{{ route('panel.coop_members.print', ['export' => 'xlsx']) }}" class="underline">{{ $w('actions.excel') }}</a>@if ($mobiles)<a href="{{ route('panel.coop_members.print', ['export' => 'xlsx', 'mobiles' => 1]) }}" class="underline">{{ $w('actions.excel_mobiles') }}</a>@endif @endif
            </p>
        @endif
    @endif
</x-layouts.panel>
