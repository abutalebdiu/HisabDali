{{-- M51.01 The subscription of one person. Needs $row, $party, $today, $days (newest first), $unpaid (by day), $gifts (null = may not be told), $last (the agreement that counts, or the last one), $reminder, $coming, $opening (paisa). Added by hand (batch 31). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Modules\MosqueDonations\Support\Subscriptions; use App\Modules\RegularDues\Support\DuePlans; use App\Support\Access\Access; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('club_people.dues.'.$k, $v); $f = fn (string $k) => __('club_people.fields.'.$k); $may = Access::allows('community.club.member.manage'); $s = $row['state']; $freqs = $row['plans']->mapWithKeys(fn ($p) => [(string) $p->getKey() => DuePlans::freq($p)]);
    $open = $days->filter(fn ($d) => ! $d['opening'] && $d['off'] === null)->values(); $label = fn (array $d) => $d['opening'] ? $w('before') : Subscriptions::dayLabel($d['day'], $freqs[$d['plan']]);
@endphp
<x-layouts.panel :title="$party->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.club_dues.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $party->name }}</h1><p class="text-gray-700">{{ Subscriptions::rate($last) }}@if ($row['now'] === null) · {{ $w('ended', ['day' => Display::date($last->ends_on)]) }}@elseif ($last->ends_on && $coming->isEmpty()) · {{ $f('last_day') }}: {{ Display::date($last->ends_on) }}@endif</p>
            @foreach ($coming as $next)@unless ($next->is($last))<p class="text-sm text-gray-600">{{ $w('next_rate', ['day' => Display::date($next->starts_on), 'rate' => Subscriptions::rate($next)]) }}</p>@endunless @endforeach</div>
        <div class="flex flex-wrap gap-2">@allowed('community.club.gift.record')<a href="{{ route('panel.club_gifts.create', ['party' => $party->getKey(), 'kind' => 'subscription']) }}" class="btn-primary">{{ $w('take') }}</a>@endallowed @if ($may && $row['now'] === null)<a href="{{ route('panel.club_dues.set', ['party' => $party->getKey()]) }}" class="btn-secondary">{{ $w('again') }}</a>@endif</div>
    </div>
    <section class="card mb-4 max-w-3xl"><p class="text-base font-medium">{{ Subscriptions::until($row) }}</p>
        <p class="mt-1">@if ($s['owed'] > 0){{ $w('not_come', ['sum' => Money::show($s['owed'])]) }} ({{ Subscriptions::missing($row) }})@elseif ($s['ahead'] > 0){{ $w('ahead', ['sum' => Money::show($s['ahead'])]) }}@else{{ $w('all_come') }}@endif</p></section>
    <div class="grid max-w-3xl gap-4 sm:grid-cols-2">
        <section class="card"><h2 class="font-semibold">{{ $w('days') }}</h2><ul class="mt-2 divide-y divide-gray-100 text-sm">
            @foreach ($days as $day)
                @php $left = $unpaid->get($day['day'].($day['opening'] ? '-' : '')); @endphp
                <li class="flex items-start justify-between gap-3 py-2"><span>{{ $label($day) }}<span class="block text-xs text-gray-600">{{ Money::show($day['amount']) }}</span></span>
                    <span class="text-right">@if ($day['off'] !== null){{ $w('state.off', ['why' => $day['off']]) }}@if ($may)<form method="POST" action="{{ route('panel.club_dues.let_off', $party) }}">@csrf<input type="hidden" name="back" value="1"><input type="hidden" name="due_day" value="{{ $day['day'] }}"><button type="submit" class="underline">{{ $w('off_back') }}</button></form>@endif
                        @elseif ($left === null)<span class="text-emerald-800">{{ $w('state.come') }}</span>@elseif ($left['left'] < $day['amount']){{ $w('state.part', ['sum' => Money::show($left['left'])]) }}@else{{ $w('state.not') }}@endif</span></li>
            @endforeach</ul></section>
        @if ($gifts !== null)<section class="card"><h2 class="font-semibold">{{ $w('gifts') }}</h2>
            @if ($gifts->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ $w('no_gifts') }}</p>@else<ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($gifts as $d)<li class="flex justify-between gap-3 py-2"><a href="{{ route('panel.club_gifts.show', $d) }}" class="underline">{{ Fmt::date($d->voucher->voucher_date->toDateString()) }}</a><span @class(['font-medium', 'line-through text-gray-500' => ! $d->counts()])>{{ Money::show((int) $d->voucher->total_paisa) }}</span></li>@endforeach</ul>@endif
            <p class="mt-3 text-sm"><a href="{{ route('panel.club_gifts.statement', $party) }}" class="underline">{{ __('club_gifts.person.statement') }}</a></p></section>@endif
    </div>
    @allowed('community.club.member.view')<p class="mt-3 text-sm"><a href="{{ route('panel.club_members.show', $party) }}" class="underline">{{ $w('member_page') }}</a></p>@endallowed
    <details class="card mt-4 max-w-3xl"><summary class="cursor-pointer font-semibold">{{ $w('reminder') }}</summary><p class="help mb-2">{{ $w('reminder_help') }}</p>@include('free_invoices::partials.copy_text', ['text' => $reminder, 'id' => 'reminder', 'label' => $w('reminder')])</details>
    @if ($may)
        @if ($open->isNotEmpty())
            <details class="card mt-4 max-w-3xl" @if ($errors->hasAny(['due_day', 'why'])) open @endif><summary class="cursor-pointer font-semibold">{{ $w('off_title') }}</summary><p class="help">{{ $w('off_help') }}</p>
                <form method="POST" action="{{ route('panel.club_dues.let_off', $party) }}" class="mt-3 space-y-3" novalidate>@csrf<div><label for="due_day" class="label">{{ $f('due_day') }}</label><select id="due_day" name="due_day" class="input">@foreach ($open as $day)<option value="{{ $day['day'] }}" @selected(old('due_day') === $day['day'])>{{ $label($day) }}</option>@endforeach</select>@error('due_day')<p class="error">{{ $message }}</p>@enderror</div><x-form.text name="why" :label="$f('why')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ $w('off_button') }}</button></form></details>
        @endif
        <details class="card mt-4 max-w-3xl" @if ($errors->has('opening')) open @endif><summary class="cursor-pointer font-semibold">{{ $f('opening') }}: {{ Money::show($opening) }}</summary><p class="help">{{ $w('opening_help') }}</p>
            <form method="POST" action="{{ route('panel.club_dues.opening', $party) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.number name="opening" :label="$f('opening')" :value="Money::toTaka($opening)" required /><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form></details>
        @if ($row['now'] !== null)
            <details class="card mt-4 max-w-3xl" @if ($errors->hasAny(['amount', 'freq', 'from'])) open @endif><summary class="cursor-pointer font-semibold">{{ $w('change') }}</summary>
                <form method="POST" action="{{ route('panel.club_dues.change', $party) }}" class="mt-3 space-y-3" novalidate>@csrf @include('mosque_donations::partials.rate', ['freq' => DuePlans::freq($last), 'amount' => Money::toTaka((int) $last->amount_paisa), 'from' => $today, 'fromHelp' => $w('change_help')])<button type="submit" class="btn-secondary">{{ $w('change_button') }}</button></form></details>
            @if ($last->ends_on === null || $coming->isNotEmpty())<details class="card mt-4 max-w-3xl" @if ($errors->has('last_day')) open @endif><summary class="cursor-pointer font-semibold">{{ $w('stop') }}</summary><p class="help">{{ $w('stop_help') }}</p>
                <form method="POST" action="{{ route('panel.club_dues.stop', $party) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.date name="last_day" :label="$f('last_day')" :value="$today" required /><button type="submit" class="btn-danger">{{ $w('stop_button') }}</button></form></details>@endif
        @endif
    @endif
</x-layouts.panel>
