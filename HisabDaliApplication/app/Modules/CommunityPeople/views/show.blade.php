{{-- M48.01 One member or donor. Needs $house, $kind, $to, $party, $row, $now, $other, $also (null = may not be told), $seats, $today, $mobiles, $may. Added by hand (batch 29). --}}
@php use App\Modules\CommunityPeople\Support\PeopleList; use App\Support\Display; $w = fn (string $k, array $v = []) => __('community_people.'.$k, $v); $since = $row->{$kind.'_since'}; $until = $row->{$kind.'_until'}; $reason = $row->{$kind.'_end_reason'}; $note = $row->{$kind.'_note'}; @endphp
<x-layouts.panel :title="$party->name">
    <p class="mb-2 text-sm"><a href="{{ $to('index') }}" class="btn-link !px-0">← {{ $w('back.'.$kind) }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $party->name }}</h1>
            <p class="text-gray-700">@if ($kind === 'member'){{ $row->number ? $w('number', ['n' => Display::number($row->number)]) : $w('no_number') }}@if ($since) · @endif @endif @if ($since){{ $w('since', ['date' => Display::date($since)]) }}@endif</p>
            @unless ($now)<p class="mt-1 font-medium text-amber-800">{{ $w('former.'.$kind) }}@if ($until) {{ $w('until', ['date' => Display::date($until)]) }}@if ($reason): {{ $reason }}@endif @endif</p>@endunless</div>
        @if ($may)<div class="flex flex-wrap gap-2">@unless ($now)<form method="POST" action="{{ $to('resume', $party) }}">@csrf<button type="submit" class="btn-primary">{{ $w('resume.'.$kind) }}</button></form>@endunless<a href="{{ $to('edit', $party) }}" class="btn-secondary">{{ __('ui.edit') }}</a></div>@endif
    </div>
    <section class="card mb-4 max-w-3xl">
        <dl class="grid gap-3 text-sm sm:grid-cols-2">
            @if ($mobiles)<div><dt class="text-gray-600">{{ $w('fields.mobile') }}</dt><dd class="font-medium">@if ($party->mobile)<a href="tel:{{ $party->mobile }}" class="underline">{{ PeopleList::mobile($party->mobile) }}</a>@else{{ $w('not_written') }}@endif</dd></div>@endif
            <div><dt class="text-gray-600">{{ $w('fields.village') }}</dt><dd class="font-medium">{{ implode(', ', array_filter([$party->address, $party->village])) ?: $w('not_written') }}</dd></div>
            @if ($kind === 'member' && $row->member_kind)<div><dt class="text-gray-600">{{ __('club_people.fields.member_kind') }}</dt><dd class="font-medium">{{ $row->kindLabel() }}</dd></div>@endif
            @if ($kind === 'donor' && $row->donor_from)<div><dt class="text-gray-600">{{ __('club_people.fields.donor_from') }}</dt><dd class="font-medium">{{ __('club_people.abroad.'.$row->donor_from) }}, {{ $row->donor_country }}</dd></div>@endif
            @if ($kind === 'donor')<div class="sm:col-span-2"><dt class="text-gray-600">{{ $w('consent.title') }}</dt><dd class="font-medium">@if ($row->show_name_on === null){{ $w('consent.never') }}@else{{ $w('consent.'.($row->show_name ? 'yes' : 'taken'), ['date' => Display::date($row->show_name_on), 'who' => $row->consentWriter?->name ?? $w('consent.somebody')]) }}@endif</dd></div>@endif
            @if ($note)<div class="sm:col-span-2"><dt class="text-gray-600">{{ $w('fields.note') }}</dt><dd class="whitespace-pre-line">{{ $note }}</dd></div>@endif
        </dl>
        @if ($also || $mobiles)<p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">@if ($also)<a href="{{ route('panel.'.$house.'_'.$other.'s.show', $party) }}" class="underline">{{ $w('also.'.$other) }}</a>@endif @if ($mobiles)<a href="{{ route('panel.parties.show', $party) }}" class="underline">{{ $w('in_parties') }}</a>@endif</p>@endif
    </section>
    @if ($seats->isNotEmpty())
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ $w('seats') }}</h2>
            <ul class="mt-2 space-y-1 text-sm">@foreach ($seats as $seat)<li><a href="{{ route('panel.committees.show', $seat->committee) }}" class="text-emerald-800 underline">{{ $seat->committee->name }}</a>: {{ $seat->postLabel() }}, {{ $w('since', ['date' => Display::date($seat->from_on)]) }}@if ($end = $seat->until_on ?? $seat->committee->ended_on) {{ $w('until', ['date' => Display::date($end)]) }}@endif</li>@endforeach</ul></section>
    @endif
    @if ($house === 'club') @include('club_people::partials.person')
    @else @allowed('community.mosque.donation.view') @include('mosque_donations::partials.donor', ['party' => $party]) @endallowed @endif
    @if ($may && $now)
        <details class="card max-w-3xl" @if ($errors->hasAny(['day', 'reason'])) open @endif><summary class="cursor-pointer font-semibold">{{ $w('end.title.'.$kind) }}</summary>
            <p class="mt-2 text-sm text-gray-700">{{ $w('end.help.'.$kind) }}</p>
            <form method="POST" action="{{ $to('end', $party) }}" class="mt-3 space-y-3" novalidate>@csrf
                <x-form.date name="day" :label="$w('fields.day')" :value="$today" required /><x-form.text name="reason" :label="$w('fields.reason')" maxlength="200" /><button type="submit" class="btn-danger">{{ $w('end.button') }}</button></form></details>
    @endif
</x-layouts.panel>
