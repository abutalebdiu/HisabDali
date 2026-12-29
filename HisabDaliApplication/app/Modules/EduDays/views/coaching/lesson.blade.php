{{-- M74.03 One lesson: everybody "came" beforehand, a tap for who did not (radio buttons, works without javascript); who taught; not held; the SMS. Written by hand (batch 44). Needs what PresenceController::lesson() gives. --}}
@php
    use App\Modules\EduBatches\Support\Lessons; use App\Modules\EduDays\Models\EduPresence; use App\Modules\EduDays\Models\EduSession; use App\Modules\EduDays\Support\Attendance; use App\Support\Display; use Carbon\CarbonImmutable;
    $s = $l->session; $held = $s === null || $s->isHeld(); $older = $students->filter(fn ($e) => $e->older)->count();
    $was = (array) old('presences', []); $picked = is_string(old('teacher')) ? old('teacher') : (string) $teacher;
    $hidden = array_filter(['form_key' => $key, 'group' => $l->group->getKey(), 'day' => $l->day, 'from' => $l->from, 'until' => $l->until, 'session' => $s?->getKey(), 'extra' => $l->planned ? null : 1]);
    $colours = ['present' => 'has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50', 'absent' => 'has-[:checked]:border-red-500 has-[:checked]:bg-red-50', 'late' => 'has-[:checked]:border-amber-500 has-[:checked]:bg-amber-50', 'told' => 'has-[:checked]:border-sky-500 has-[:checked]:bg-sky-50'];
@endphp
<x-layouts.panel :title="$l->group->label()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.coaching_days.index', ['day' => $l->day]) }}" class="btn-link !px-0">← {{ __('edu_days.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $l->group->label() }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('coaching_batches.weekdays.'.Lessons::weekday($l->day)) }}, {{ Display::date(CarbonImmutable::parse($l->day)) }} · {{ Lessons::span($l->from, $l->until) }}@if (! $l->planned) · {{ __('edu_days.extra') }}@endif</p>
    @foreach (['form', 'day', 'from', 'until', 'why', 'teacher', 'presences', 'presences.*', 'pick', 'session'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($paid)<p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('edu_days.paid') }}</p>@endif
    @if ($ahead)<p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('edu_days.ahead') }}</p>@endif
    @if (! $held)<p class="card mb-3 max-w-2xl">{{ __('edu_days.not_held', ['why' => __('edu_days.why.'.$s->why)]) }}</p>@endif

    @if ($tell !== null && $tell['absent'] > 0)
        <section class="card mb-4 max-w-2xl space-y-2 text-sm"><p class="font-medium">{{ __('edu_days.tell.count', ['n' => Display::number($tell['absent'])]) }}@if ($tell['sent'] > 0) {{ __('edu_days.tell.sent', ['n' => Display::number($tell['sent'])]) }}@endif</p>
            @if ($tell['block'] === 'off')<p class="text-gray-600">{{ __('edu_days.tell.off') }} <a href="{{ route('panel.coaching_messages.index') }}#settings" class="underline">{{ __('edu_days.tell.on_go') }}</a></p>
            @elseif ($tell['block'] === null && $tell['plan']['ready'] !== [])<a href="{{ route('panel.coaching_days.tell', $s) }}" class="btn-secondary">{{ __('edu_days.tell.button') }}</a>@endif</section>
    @endif

    @if ($record)
        <form method="POST" action="{{ route('panel.coaching_days.store') }}" class="max-w-2xl" novalidate>@csrf
            @foreach ($hidden as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<input type="hidden" name="state" value="{{ EduSession::HELD }}"><input type="hidden" name="presences[0]" value="present">
            @if ($older > 0)<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('edu_days.older', ['n' => Display::number($older)]) }}@if ($names) <a href="{{ route('panel.coaching_students.consent', ['group' => $l->group->getKey()]) }}" class="underline">{{ __('edu_students.consent.paper') }}</a>@endif</p>@endif
            @if ($students->isEmpty())<p class="card text-gray-600">{{ __('edu_days.nobody') }}</p>
            @else<ul class="card divide-y divide-gray-100 !p-0">@foreach ($students as $e)@php $id = (string) $e->student_id; $now = $was[$id] ?? $states[$id] ?? EduPresence::PRESENT; @endphp
                <li class="px-3 py-3 sm:px-4"><fieldset><legend class="mb-2 font-medium">@if ($e->roll !== null)<span class="tabular-nums text-gray-600">{{ Display::number($e->roll) }}.</span> @endif{{ Attendance::who($e->student, $names) }}</legend>
                    <div class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">@foreach (['present', 'absent', 'late', 'told'] as $state)<label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 {{ $colours[$state] }}"><input type="radio" name="presences[{{ $id }}]" value="{{ $state }}" class="h-5 w-5 shrink-0" @checked($now === $state)> {{ __('edu_days.states.'.$state) }}</label>@endforeach</div></fieldset></li>@endforeach</ul>
            <p class="mt-1 text-xs text-gray-500">{{ __('edu_days.told_help') }}</p>@endif
            <div class="mt-4 max-w-sm"><label for="teacher" class="label">{{ __('edu_days.teacher') }}</label><select id="teacher" name="teacher" class="input"><option value="">{{ __('edu_days.no_teacher') }}</option>@foreach ($teachers + ($l->teacher !== null && ! isset($teachers[$teacher]) ? [$teacher => $l->teacher->name] : []) as $id => $name)<option value="{{ $id }}" @selected($picked === (string) $id)>{{ $name }}</option>@endforeach</select></div>
            <button type="submit" class="btn-primary mt-4 w-full sm:w-auto">{{ __('edu_days.buttons.save') }}</button>
        </form>

        <details class="card mt-5 max-w-2xl" @if ($errors->has('why')) open @endif><summary class="cursor-pointer font-medium">{{ __('edu_days.buttons.missed') }}</summary>
            <form method="POST" action="{{ route('panel.coaching_days.store') }}" class="mt-3">@csrf
                @foreach ($hidden as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<input type="hidden" name="state" value="{{ EduSession::MISSED }}">
                <p class="mb-2 text-sm text-gray-600">{{ __('edu_days.why_ask') }}</p>
                <div class="grid gap-2 sm:grid-cols-2">@foreach (EduSession::WHY as $why)<button type="submit" name="why" value="{{ $why }}" class="btn-secondary">{{ __('edu_days.why.'.$why) }}</button>@endforeach</div>
            </form></details>
        @if ($s !== null)<details class="mt-3 max-w-2xl text-sm"><summary class="cursor-pointer text-gray-700">{{ __('edu_days.buttons.undo') }}</summary><form method="POST" action="{{ route('panel.coaching_days.undo', $s) }}" class="mt-2">@csrf<p class="mb-2 text-gray-600">{{ __('edu_days.undo_help') }}</p><button type="submit" class="btn-secondary">{{ __('edu_days.buttons.undo') }}</button></form></details>@endif
    @elseif ($s !== null && $held)
        <section class="card max-w-2xl text-sm"><p class="text-gray-600">{{ __('edu_days.teacher') }}: {{ $l->teacher?->name ?? __('edu_days.no_teacher') }}</p>
            @if ($states === [])<p class="mt-2">{{ __('edu_days.held_only') }}</p>
            @else<ul class="mt-2 divide-y divide-gray-100">@foreach ($students as $e)@continue(! isset($states[(string) $e->student_id]))<li class="flex justify-between gap-3 py-2"><span>@if ($e->roll !== null){{ Display::number($e->roll) }}. @endif{{ Attendance::who($e->student, $names) }}</span><span>{{ __('edu_days.states.'.$states[(string) $e->student_id]) }}</span></li>@endforeach</ul>@endif</section>
    @endif
</x-layouts.panel>
