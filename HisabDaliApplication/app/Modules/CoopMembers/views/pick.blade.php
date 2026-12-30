{{-- M49.01 Somebody of M10 becomes a member with one press. Needs $people, $words. Added by hand (batch 30). --}}
@php use App\Modules\CommunityPeople\Support\PeopleList; @endphp
<x-layouts.panel :title="__('community_people.pick.title.member')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.coop_members.index') }}" class="btn-link !px-0">← {{ __('community_people.back.member') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('community_people.pick.title.member') }}</h1>
    <form method="GET" action="{{ route('panel.coop_members.pick') }}" class="mb-3 flex gap-2" role="search"><input type="search" name="q" value="{{ $words }}" class="input sm:max-w-md" placeholder="{{ __('community_people.search.donor') }}" aria-label="{{ __('community_people.search.donor') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($people->isEmpty())<p class="card text-gray-600">{{ __('community_people.pick.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($people as $party)
                <li class="flex items-center justify-between gap-3 px-4 py-3"><span class="min-w-0"><span class="block font-medium">{{ $party->name }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$party->village, \App\Support\Display::digits(\App\Support\Audit\Mask::mobile($party->mobile))])) }}</span></span>
                    <form method="POST" action="{{ route('panel.coop_members.store') }}">@csrf<input type="hidden" name="party_id" value="{{ $party->getKey() }}"><button type="submit" class="btn-secondary shrink-0">{{ __('community_people.pick.button.member') }}</button></form></li>
            @endforeach
        </ul>
        <div class="mt-3">{{ $people->links() }}</div>
    @endif
</x-layouts.panel>
