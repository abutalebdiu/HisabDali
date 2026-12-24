{{-- M48 Links between the lists of a mosque, from batch 31 also of a club (M51); a building or an association has the committees only. Needs $at (members, donors, dues, committees). Added by hand (batch 29). --}}
@php
    use App\Modules\CommunityPeople\Support\CommunityAccess; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness;
    $on = CurrentBusiness::get()?->enabledModules() ?? []; $nav = $house ?? (in_array('M48', $on, true) ? 'mosque' : (in_array('M51', $on, true) ? 'club' : null)); $see = fn (string $what) => $nav !== null && Access::allows('community.'.$nav.'.'.$what.'.view');
    $links = array_filter([
        'members' => $see('member') ? ['panel.'.$nav.'_members.index', __('community_people.titles.member')] : null,
        'dues' => $nav === 'club' && $see('member') ? ['panel.club_dues.index', __('club_people.dues.title')] : null,
        'donors' => $see('donor') ? ['panel.'.$nav.'_donors.index', __('community_people.titles.donor')] : null,
        'committees' => CommunityAccess::allows('committee.view') ? ['panel.committees.index', __('committees.title')] : null,
    ]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('community_people.nav') }}">
    @foreach ($links as $key => [$route, $label])
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ $label }}</a>
    @endforeach
</nav>
