{{-- M48.01, M49.06 Links between people, committees, meetings and decisions of a mosque, an association, a building or a club; only what the business has and the person may see. Needs $at (committees, meetings, decisions). Added by hand (batch 31). --}}
@php
    use App\Modules\CommunityPeople\Support\CommunityAccess; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use Illuminate\Support\Facades\Route;
    $start = CommunityAccess::start(CurrentBusiness::get());
    $links = array_filter([
        'members' => ['community.mosque' => ['panel.mosque_members.index', 'community.mosque.member.view', 'members'], 'community.association' => ['panel.coop_members.index', 'community.association.member.view', 'members'], 'community.building' => ['panel.flats.people', 'community.building.flat.view', 'flats'], 'community.club' => ['panel.club_members.index', 'community.club.member.view', 'members']][$start] ?? null,
        'donors' => ['community.mosque' => ['panel.mosque_donors.index', 'community.mosque.donor.view', 'donors'], 'community.club' => ['panel.club_donors.index', 'community.club.donor.view', 'donors']][$start] ?? null,
        'committees' => ['panel.committees.index', CommunityAccess::key('committee.view'), 'committees'],
        'meetings' => ['panel.meetings.index', CommunityAccess::key('meeting.view'), 'meetings'],
        'decisions' => ['panel.meetings.decisions.index', CommunityAccess::key('meeting.view'), 'decisions'],
    ], fn (?array $l) => $l !== null && Access::allows($l[1]) && Route::has($l[0]));
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('committees.links.label') }}">
    @foreach ($links as $key => [$route, , $label])
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('committees.links.'.$label) }}</a>
    @endforeach
</nav>
