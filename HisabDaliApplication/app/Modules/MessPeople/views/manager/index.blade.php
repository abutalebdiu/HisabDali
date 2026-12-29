{{-- M54.06 Who runs the mess now and before, and to whom to hand it over. Added by hand (batch 33). --}}
@php use App\Modules\MessPeople\Requests\HandoverRequest; use App\Modules\MessPeople\Support\Logins; use App\Support\Display; $w = fn (string $k, array $v = []) => __('mess_people.handover.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-2 text-xl font-semibold">{{ $w('title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    <section class="card mb-4 max-w-2xl"><h2 class="text-sm font-medium text-gray-600">{{ $w('now') }}</h2>
        <p class="text-lg font-semibold">{{ $name }}</p>
        @if ($now)<p class="text-sm text-gray-600">{{ $w('since', ['date' => Display::date($now->from_on)]) }}</p>@endif
        @if ($ownerRuns)<p class="mt-1 text-sm text-gray-600">{{ $w('owner_runs') }}</p>@elseif (! Logins::live($now->member))<p class="mt-1 text-sm text-gray-600">{{ $w('no_login', ['name' => $name]) }}</p>@endif
        @if ($mayAccept)<p class="mt-3"><a href="{{ route('panel.mess_manager.paper', $now) }}" class="btn-primary">{{ $w('see_paper') }}</a></p>@endif
    </section>

    @if ($changes)
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('pick') }}</h2>
            @if ($people->isEmpty() && ! $ownerToo)<p class="mt-2 text-gray-600">{{ $w('nobody') }}</p> <a href="{{ route('panel.mess_members.create') }}" class="btn-secondary mt-2">{{ __('mess_people.members.add') }}</a>
            @else
                <form method="GET" action="{{ route('panel.mess_manager.hand') }}" class="mt-2">
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($people as $member)<label class="flex items-center gap-2 rounded-lg border border-gray-200 p-3"><input type="radio" name="to" value="{{ $member->getKey() }}" required> <span>{{ $member->name() }}<span class="block text-xs text-gray-600">@include('mess_people::partials.login_state', ['member' => $member])</span></span></label>@endforeach
                        @if ($ownerToo)<label class="flex items-center gap-2 rounded-lg border border-gray-200 p-3"><input type="radio" name="to" value="{{ HandoverRequest::OWNER }}" required> <span>{{ $ownerName }}<span class="block text-xs text-gray-600">{{ __('mess_people.owner') }}</span></span></label>@endif
                    </div>
                    <button type="submit" class="btn-primary mt-3">{{ $w('next') }}</button>
                </form>
            @endif
        </section>
    @endif

    @if ($all->isNotEmpty())
        <h2 class="mb-2 font-semibold">{{ $w('before') }}</h2>
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0">
            @foreach ($all as $row)
                <li class="flex items-center justify-between gap-3 px-4 py-3"><span><span class="block font-medium">{{ $row->name() }}</span><span class="block text-sm text-gray-600">{{ Display::date($row->from_on) }} – {{ $row->until_on === null ? __('mess_people.seat.now') : Display::date($row->until_on) }} · {{ $row->accepted_at ? $w('accepted', ['date' => Display::date($row->accepted_at->timezone('Asia/Dhaka'))]) : $w('not_accepted') }}</span></span>
                    @if ($papers && $row->sheet() !== [])<a href="{{ route('panel.mess_manager.paper', $row) }}" class="btn-link shrink-0">{{ $w('see_paper') }}</a>@endif</li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
