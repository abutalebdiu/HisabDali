{{-- M51.02 The pages of what is given to a club. Needs $at (index, grants, things, foreign, reports, donors). Added by hand (batch 31). --}}
@php $links = ['index' => 'club_gifts.index', 'grants' => 'club_grants.index', 'things' => 'club_gifts.things.index', 'foreign' => 'club_gifts.foreign.index', 'reports' => 'club_gifts.reports', 'donors' => 'club_gifts.reports.donors']; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('club_gifts.nav.label') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route('panel.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('club_gifts.nav.'.$key) }}</a>
    @endforeach
</nav>
