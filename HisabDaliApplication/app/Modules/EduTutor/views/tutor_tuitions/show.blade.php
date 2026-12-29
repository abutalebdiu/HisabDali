{{-- M75.01, M75.02 One place: who learns here, when, the fee and its date, a month without lessons, the end. Written by hand (batch 44). Needs what EduTuitionController::show gives. --}}
@php
    use App\Modules\EduBatches\Support\Lessons; use App\Modules\FlatCharges\Support\Rates as Months; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $open = $place->isOpen(); $change = $open && $manage && $mayFee;
@endphp
<x-layouts.panel :title="$place->name()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.tutor_tuitions.index') }}" class="btn-link !px-0">← {{ __('tutor_tuitions.title') }}</a></p>
    <div class="mb-3 flex max-w-3xl flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $place->name() }}</h1><p class="text-sm text-gray-600">{{ $open ? __('tutor_tuitions.from', ['day' => Display::date($place->starts_on)]) : __('tutor_tuitions.until', ['day' => Display::date($place->closed_on)]) }}</p></div>
        @if ($change)<a href="{{ route('panel.tutor_tuitions.edit', $place) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endif
    </div>
    @if ($errors->any())<div class="alert-error mb-3 max-w-3xl" role="alert">@foreach (array_unique($errors->all()) as $words)<p>{{ $words }}</p>@endforeach</div>@endif
    <div class="max-w-3xl space-y-4">
        <section class="card"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ __('tutor_tuitions.parts.student') }}</h2>@if ($change)<a href="{{ route('panel.tutor_tuitions.student', $place) }}" class="btn-secondary">+ {{ __('tutor_tuitions.another') }}</a>@endif</div>
            @if ($here->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('tutor_tuitions.none.students') }}</p>
            @else<ul class="mt-1 divide-y divide-gray-100">@foreach ($here as $e)@php $id = (string) $e->student_id; $owed = $dues['of'][$id] ?? 0; @endphp<li class="flex items-center gap-3 py-2"><a href="{{ route('panel.tutor_students.show', $e->student) }}" class="min-w-0 flex-1"><span class="font-medium text-emerald-800">{{ $e->student->label() }}</span><span class="block text-sm text-gray-600">{{ $e->student->party?->name }}@if (($own[$id] ?? null) !== null) · {{ __('tutor_tuitions.own_sum', ['sum' => Money::show($own[$id])]) }}@endif</span></a>
                @if ($fees && $owed > 0)<span class="shrink-0 text-right text-sm"><strong class="tabular-nums">{{ __('edu_fees.owes', ['sum' => Money::show($owed)]) }}</strong>@if ($take)<a href="{{ route('panel.tutor_fees.take', $e->student->party_id) }}" class="block underline">{{ __('edu_fees.tutor.buttons.take') }}</a>@endif</span>@endif</li>@endforeach</ul>@endif</section>
        @if ($open)
            <section class="card"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ __('tutor_tuitions.parts.days') }}</h2>@if ($manage)<a href="{{ route('panel.tutor_tuitions.times.create', $place) }}" class="btn-link !px-0">+ {{ __('tutor_tuitions.steps.time') }}</a>@endif</div>
                @if ($times->isEmpty())<p class="mt-1 text-sm text-amber-800">{{ __('tutor_tuitions.none.times') }}</p>@endif
                @foreach ($times as $s)<div class="mt-2 border-t border-gray-100 pt-2 text-sm"><p>{{ Lessons::text($s) }}@if ($s->starts_on->toDateString() > $today) ({{ __('tutor_tuitions.from', ['day' => Display::date($s->starts_on)]) }})@endif @if ($s->ends_on) ({{ __('tutor_tuitions.until', ['day' => Display::date($s->ends_on)]) }})@endif</p>
                    @if ($manage && $s->ends_on === null)<div class="mt-1 flex flex-wrap items-center gap-3"><a href="{{ route('panel.tutor_tuitions.times.edit', $s) }}" class="btn-link !px-0">{{ __('tutor_tuitions.steps.time_change') }}</a>@if ($times->count() > 1)<form method="POST" action="{{ route('panel.tutor_tuitions.times.stop', $s) }}">@csrf<input type="hidden" name="last" value="{{ $today }}"><button type="submit" class="btn-link !px-0">{{ __('tutor_tuitions.steps.time_stop') }}</button></form>@endif</div>@endif</div>@endforeach</section>
            @if ($fees)<section class="card"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ __('tutor_tuitions.parts.fee') }}</h2>@if ($change)<a href="{{ route('panel.tutor_tuitions.fee', $place) }}" class="btn-link !px-0">{{ __('tutor_tuitions.steps.fee') }}</a>@endif</div>
                <p class="mt-1 text-lg font-semibold tabular-nums">{{ $fee === null ? __('tutor_tuitions.none.fee') : Money::show($fee) }}</p>
                @if ($next)<p class="text-sm text-gray-600">{{ __('tutor_tuitions.next_fee', ['month' => Months::month($next['month']), 'sum' => Money::show($next['sum'])]) }}</p>@endif
                <p class="text-sm text-gray-600">{{ __('tutor_tuitions.due.'.($place->pays ?? 'ahead'), ['day' => Display::number($place->due_day)]) }}{{ __('tutor_tuitions.stop') }} {{ __('tutor_tuitions.remind.'.($place->remind ? 'on' : 'off')) }}</p>
                @if ($change && $here->isNotEmpty())<details class="mt-3" @if ($paused !== []) open @endif><summary class="cursor-pointer text-sm font-medium">{{ __('tutor_tuitions.pause.title') }}</summary><p class="help mt-1">{{ __('tutor_tuitions.pause.help') }}</p>
                    <div class="mt-2 space-y-2">@foreach ($months as $m => $name)@php $off = in_array($m.'-01', $paused, true); @endphp<form method="POST" action="{{ route('panel.tutor_tuitions.pause', $place) }}" class="flex items-center justify-between gap-3 text-sm">@csrf<input type="hidden" name="month" value="{{ $m }}">@if ($off)<input type="hidden" name="back" value="1">@endif<span>{{ $name }}@if ($off) <span class="text-amber-800">({{ __('tutor_tuitions.pause.is') }})</span>@endif</span><button type="submit" class="btn-secondary">{{ __('tutor_tuitions.pause.'.($off ? 'back' : 'do')) }}</button></form>@endforeach</div></details>@endif</section>@endif
            @if ($manage)<details class="card"><summary class="cursor-pointer text-sm text-gray-700">{{ __('tutor_tuitions.steps.end') }}</summary><p class="help mt-2">{{ __('tutor_tuitions.help.end') }}</p>
                <form method="POST" action="{{ route('panel.tutor_tuitions.end', $place) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div><x-form.date name="day" :label="__('tutor_tuitions.fields.day')" :value="$today" required /></div><button type="submit" class="btn-secondary">{{ __('tutor_tuitions.steps.end_do') }}</button></form></details>@endif
        @elseif ($manage)
            <form method="POST" action="{{ route('panel.tutor_tuitions.go_on', $place) }}" class="card">@csrf<p class="text-sm text-gray-600">{{ __('tutor_tuitions.help.go_on') }}</p><button type="submit" class="btn-secondary mt-2">{{ __('tutor_tuitions.steps.go_on') }}</button></form>
        @endif
    </div>
</x-layouts.panel>
