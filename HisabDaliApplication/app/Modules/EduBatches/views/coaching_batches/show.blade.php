{{-- M74.01 One batch: times, days off, students, fees (only with the key), starting, ending, calling off. Written by hand (batch 43). Needs $batch, $count, $students (or null), $lessons, $offs, $today, $dues (or null), $mayManage, $mayAdmit, $used. --}}
@php
    use App\Modules\EduBatches\Models\EduBatch; use App\Modules\EduBatches\Support\Batches; use App\Modules\EduBatches\Support\Lessons; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $free = Batches::free($batch, $count); $day = fn (string $d) => Display::date(CarbonImmutable::parse($d));
@endphp
<x-layouts.panel :title="$batch->name()">
    <a href="{{ route('panel.coaching_batches.index') }}" class="btn-link !px-0">← {{ __('coaching_batches.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $batch->name() }}</h1>
            <p class="text-sm text-gray-600">{{ implode(' · ', array_filter([__('coaching_batches.states.'.$batch->state), $batch->subject, Display::digits((string) $batch->operation->code), __('coaching_batches.from_day', ['day' => Display::date($batch->starts_on)]), $batch->closed_on ? __('coaching_batches.closed_day', ['day' => Display::date($batch->closed_on)]) : ($batch->ends_on ? __('coaching_batches.to_day', ['day' => Display::date($batch->ends_on)]) : null)])) }}</p></div>
        <div class="flex gap-2">@if ($mayManage && $batch->isOpen())<a href="{{ route('panel.coaching_batches.edit', $batch) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endif
            @if ($lessons->isNotEmpty())<a href="{{ route('panel.coaching_batches.print', ['batch' => $batch->id]) }}" class="btn-secondary">{{ __('coaching_batches.buttons.print') }}</a>@endif</div>
    </div>
    @if ($batch->reason)<p class="card mb-3 max-w-3xl text-sm text-gray-700">{{ __('coaching_batches.reason_line', ['reason' => $batch->reason]) }}</p>@endif
    @if ($batch->isRunning() && $batch->ends_on && $batch->ends_on->toDateString() < $today)<p class="card mb-3 max-w-3xl border-amber-300 text-sm">{{ __('coaching_batches.end_passed', ['day' => Display::date($batch->ends_on)]) }}</p>@endif
    @if ($batch->state === EduBatch::PLANNED && $mayManage)<form method="POST" action="{{ route('panel.coaching_batches.start', $batch) }}" class="mb-3">@csrf<button type="submit" class="btn-secondary !py-3">{{ __('coaching_batches.buttons.start') }}</button></form>@endif
    <p class="mb-4"><b class="text-lg">{{ __('coaching_batches.students_n', ['n' => Display::number($count)]) }}</b>@if ($free !== null && $batch->isOpen()) · <span @class(['text-amber-800' => $free <= 0])>{{ $free > 0 ? __('coaching_batches.free_n', ['n' => Display::number($free)]) : ($free === 0 ? __('coaching_batches.full') : __('coaching_batches.over_n', ['n' => Display::number(-$free)])) }}</span>@endif</p>
    @if ($mayAdmit && Route::has('panel.coaching_students.create'))<p class="mb-4"><a href="{{ route('panel.coaching_students.create', ['group' => $batch->group_id]) }}" class="btn-primary !py-3">+ {{ __('coaching_batches.buttons.admit') }}</a></p>@endif

    @if ($batch->isOpen())
        <section class="card mb-4 max-w-3xl">
            <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ __('coaching_batches.sections.times') }}</h2>@if ($mayManage)<a href="{{ route('panel.coaching_batches.lessons.create', $batch) }}" class="btn-secondary">+ {{ __('coaching_batches.buttons.time') }}</a>@endif</div>
            @if ($lessons->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ __('coaching_batches.none.times') }}</p>
            @else
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($lessons as $s)
                        <li class="py-3"><span class="font-medium">{{ Lessons::text($s) }}</span>
                            <span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$s->party?->name, $s->starts_on->toDateString() > $today ? __('coaching_batches.from_day', ['day' => Display::date($s->starts_on)]) : null, $s->ends_on ? __('coaching_batches.to_day', ['day' => Display::date($s->ends_on)]) : null])) }}</span>
                            @if ($mayManage)
                                <span class="mt-1 flex flex-wrap gap-x-4 text-sm"><a class="btn-link !px-0" href="{{ route('panel.coaching_batches.lessons.edit', $s) }}">{{ __('coaching_batches.buttons.change') }}</a><a class="btn-link !px-0" href="{{ route('panel.coaching_batches.lessons.day', $s) }}">{{ __('coaching_batches.buttons.day') }}</a></span>
                                <details class="text-sm" @if (old('lesson_id') === (string) $s->id) open @endif><summary class="cursor-pointer text-red-700">{{ __('coaching_batches.buttons.stop') }}</summary>
                                    <form method="POST" action="{{ route('panel.coaching_batches.lessons.stop', $s) }}" class="mt-2 max-w-xs space-y-2" novalidate>@csrf<input type="hidden" name="lesson_id" value="{{ $s->id }}"><x-form.date name="last" :id="'last_'.$s->id" :label="__('coaching_batches.fields.last')" :value="$today" required /><button type="submit" class="btn-danger">{{ __('coaching_batches.buttons.save') }}</button></form></details>
                            @endif</li>
                    @endforeach
                </ul>
            @endif
            @if ($offs !== [])
                <h3 class="mt-3 font-medium">{{ __('coaching_batches.sections.offs') }}</h3>
                <ul class="divide-y divide-gray-100 text-sm">@foreach ($offs as $o)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span>{{ $day($o->day) }}, {{ Lessons::clock((string) Lessons::more($o->lesson)['from']) }} · {{ $o->moved ? __('coaching_batches.moved_to', ['day' => $day($o->moved['day']), 'time' => Lessons::clock($o->moved['from'])]) : __('coaching_batches.off') }} ({{ $o->why }})</span>
                    @if ($mayManage)<form method="POST" action="{{ route('panel.coaching_batches.lessons.back', $o->lesson) }}">@csrf<input type="hidden" name="day" value="{{ $o->day }}"><input type="hidden" name="back_id" value="{{ $o->lesson->id.$o->day }}">@if (old('back_id') === $o->lesson->id.$o->day)@include('edu_batches::partials.ask')@endif<button type="submit" class="btn-link !px-0">{{ __('coaching_batches.buttons.undo') }}</button></form>@endif</li>@endforeach</ul>
            @endif
        </section>
    @endif

    @if ($dues !== null && $batch->state !== EduBatch::CANCELLED)
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('coaching_batches.sections.dues') }}</h2>
            @if ($dues['asked'] === 0)<p class="mt-2 text-sm text-gray-600">{{ __('coaching_batches.dues.none') }}</p>
            @else<dl class="mt-2 grid grid-cols-3 gap-2">@foreach (['paid', 'owed', 'late'] as $k)<div><dt class="text-xs text-gray-600">{{ __('coaching_batches.dues.'.$k) }}</dt><dd class="font-semibold">{{ Money::show($dues[$k]) }}</dd></div>@endforeach</dl>@endif</section>
    @endif

    @if ($students !== null && $batch->state !== EduBatch::CANCELLED)
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('coaching_batches.sections.students') }}</h2>
            @if ($students->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ __('coaching_batches.none.students') }}</p>
            @else<ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($students as $e)<li class="flex justify-between gap-3 py-2"><span>@if (Route::has('panel.coaching_students.show'))<a class="underline decoration-gray-300" href="{{ route('panel.coaching_students.show', $e->student) }}">{{ $e->student->label() }}</a>@else{{ $e->student->label() }}@endif<span class="block text-gray-600">{{ implode(' · ', array_filter([$e->roll === null ? null : __('coaching_batches.columns.roll').' '.Display::number($e->roll), __('coaching_batches.from_day', ['day' => Display::date($e->from_on)])])) }}</span></span>
                @if ($dues !== null && ($dues['of'][(string) $e->student_id] ?? 0) > 0)<span class="shrink-0 text-right">{{ __('coaching_batches.dues.owed') }} <b>{{ Money::show($dues['of'][(string) $e->student_id]) }}</b></span>@endif</li>@endforeach</ul>@endif</section>
    @endif

    @if ($mayManage)
        <section class="max-w-3xl space-y-3">
            @if ($batch->isRunning())
                <details class="card" @if ($errors->has('day') || $errors->has('same') && session('asked') === 'students_left') open @endif><summary class="cursor-pointer font-medium">{{ __('coaching_batches.buttons.finish') }}</summary>
                    <form method="POST" action="{{ route('panel.coaching_batches.finish', $batch) }}" class="mt-3 max-w-md space-y-3" novalidate>@csrf
                        <x-form.date name="day" id="finish_day" :label="__('coaching_batches.fields.last')" :value="$today" :max="$today" required /><p class="help">{{ __('coaching_batches.help.finish') }}</p>
                        @if (session('asked') === 'students_left')@include('edu_batches::partials.ask', ['yes' => __('coaching_batches.form.yes_finish')])@endif
                        <button type="submit" class="btn-primary !py-3">{{ __('coaching_batches.buttons.finish') }}</button></form></details>
            @endif
            @if ($batch->isOpen())
                @if ($used)@unless ($batch->isRunning())<p class="help">{{ __('coaching_batches.help.used') }}</p>@endunless
                @else<details class="card" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('coaching_batches.buttons.cancel') }}</summary><form method="POST" action="{{ route('panel.coaching_batches.cancel', $batch) }}" class="mt-3 max-w-md space-y-3" novalidate>@csrf<p class="help">{{ __('coaching_batches.help.cancel') }}</p><x-form.text name="reason" id="cancel_reason" :label="__('coaching_batches.fields.reason')" maxlength="300" required /><button type="submit" class="btn-danger">{{ __('coaching_batches.buttons.cancel') }}</button></form></details>@endif
            @else
                <details class="card" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium">{{ __('coaching_batches.buttons.'.($batch->state === EduBatch::FINISHED ? 'reopen' : 'back')) }}</summary><form method="POST" action="{{ route('panel.coaching_batches.reopen', $batch) }}" class="mt-3 max-w-md space-y-3" novalidate>@csrf
                    <x-form.text name="reason" id="reopen_reason" :label="__('coaching_batches.fields.reason')" maxlength="300" required />
                    @if ($batch->state === EduBatch::FINISHED)<p class="help">{{ __('coaching_batches.help.reopen') }}</p>@if ($count > 0)<label class="flex items-center gap-2 py-1 text-sm"><input type="checkbox" name="students" value="1" checked class="size-5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-600">{{ __('coaching_batches.form.students_back') }}</label>@endif @endif
                    <button type="submit" class="btn-secondary !py-3">{{ __('coaching_batches.buttons.'.($batch->state === EduBatch::FINISHED ? 'reopen' : 'back')) }}</button></form></details>
            @endif
        </section>
    @endif
</x-layouts.panel>
