{{-- M49.06 One decision with its state and the form that changes it. Needs $decision, $today, $may, $inside (on the page of its meeting). Added by hand (batch 31). --}}
@php use App\Support\Display; $d = $decision; $w = fn (string $k, array $v = []) => __('meetings.'.$k, $v); $late = $d->isLate($today); $id = (string) $d->getKey(); @endphp
<div class="flex flex-wrap items-baseline justify-between gap-x-3"><span class="font-semibold">{{ $w('decision_no', ['number' => $d->numberLabel()]) }}</span><span @class(['text-sm', 'font-medium text-amber-800' => $late, 'text-gray-600' => ! $late])>{{ $late ? $w('late') : $w('decision_states.'.$d->state) }}@if ($d->state_on) ({{ Display::date($d->state_on) }})@endif</span></div>
<p class="mt-1 whitespace-pre-line">{{ $d->words }}</p>
<p class="mt-1 text-sm text-gray-600">{{ $d->votesLabel() }}@if ($d->whoName() !== '') · {{ $w('who_does', ['name' => $d->whoName()]) }}@endif @if ($d->until_on) · {{ $w('until', ['date' => Display::date($d->until_on)]) }}@endif</p>
@if ($d->state_words)<p class="mt-1 text-sm text-gray-700">{{ $d->state_words }}</p>@endif
@unless ($inside)<p class="mt-1 text-sm"><a href="{{ route('panel.meetings.show', $d->meeting) }}" class="text-emerald-800 underline">{{ $d->meeting->label() }}</a>, {{ Display::date($d->meeting->day) }}</p>@endunless
@if ($may)
    <div class="mt-2 flex flex-wrap items-start gap-x-4 gap-y-1 text-sm">
        <details><summary class="cursor-pointer py-1 text-emerald-800">{{ $w($d->state === 'open' ? 'state.title' : 'state.change') }}</summary>
            <form method="POST" action="{{ route('panel.meetings.decisions.state', $d) }}" class="mt-2 space-y-2" novalidate>@csrf
                <label class="label" for="words_{{ $id }}">{{ $w('fields.state_words') }}</label><input type="text" id="words_{{ $id }}" name="state_words" maxlength="300" class="input">
                <div class="flex flex-wrap gap-2">@foreach (['done', 'dropped', 'open'] as $to)@if ($to !== $d->state)<button type="submit" name="state" value="{{ $to }}" @class(['btn-primary' => $to === 'done', 'btn-secondary' => $to !== 'done'])>{{ $w('state.'.$to) }}</button>@endif @endforeach</div></form></details>
        @if ($inside && $d->meeting_id && $meeting->state === 'held')<a href="{{ route('panel.meetings.decisions.edit', $d) }}" class="py-1 text-emerald-800 underline">{{ __('ui.edit') }}</a>@endif
    </div>
@endif
