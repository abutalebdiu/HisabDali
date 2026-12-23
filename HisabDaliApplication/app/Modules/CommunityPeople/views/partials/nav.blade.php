{{-- M48 Links between the lists of a mosque. Needs $at (members, donors, committees). Added by hand (batch 29). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'members' => Access::allows('community.mosque.member.view') ? ['panel.mosque_members.index', __('community_people.titles.member')] : null,
        'donors' => Access::allows('community.mosque.donor.view') ? ['panel.mosque_donors.index', __('community_people.titles.donor')] : null,
        'committees' => Access::allows('community.mosque.committee.view') ? ['panel.committees.index', __('committees.title')] : null,
    ]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('committees.nav') }}">
    @foreach ($links as $key => [$route, $label])
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ $label }}</a>
    @endforeach
</nav>
