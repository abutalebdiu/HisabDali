{{-- M74.03 The lessons of a day as cards (/panel/coaching_days). Written by hand (batch 44). Needs $day, $today, $lessons (Sessions::on), $record, $names, $missing (or null). --}}
@php use App\Modules\EduBatches\Support\Lessons; use App\Modules\EduDays\Support\Attendance; use App\Modules\EduDays\Support\DaySettings; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable; $d = CarbonImmutable::parse($day); $title = $day === $today ? __('edu_days.title') : __('edu_days.title_day', ['day' => Display::date($d)]); @endphp
<x-layouts.panel :title="$title">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('edu_days.intro') }}</p>
    @include('edu_days::partials.nav', ['at' => 'today'])
    @foreach (['form', 'day'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <div class="mb-3 flex max-w-2xl flex-wrap items-center justify-between gap-2 text-sm">
        <a class="btn-secondary" href="{{ route('panel.coaching_days.index', ['day' => $d->subDay()->toDateString()]) }}">← {{ __('edu_days.before') }}</a>
        <span class="font-medium">{{ __('coaching_batches.weekdays.'.Lessons::weekday($day)) }}, {{ Display::date($d) }}</span>
        @if ($day < $today)<a class="btn-secondary" href="{{ route('panel.coaching_days.index', ['day' => $d->addDay()->toDateString()]) }}">{{ __('edu_days.after') }} →</a>@else<span></span>@endif
    </div>
    @if (! $record && Access::allows('education.coaching.presence.record'))<p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('edu_days.old', ['n' => Display::number(DaySettings::get('back_days'))]) }}</p>@endif
    @if ($lessons->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('edu_days.none') }}@allowed('education.coaching.batch.view') <a href="{{ route('panel.coaching_batches.week') }}" class="underline">{{ __('edu_days.times_go') }}</a>@endallowed</p>
    @else
        <ul class="max-w-2xl space-y-3">@foreach ($lessons as $l)@php $s = $l->session; $at = route('panel.coaching_days.lesson', ['group' => $l->group->getKey(), 'day' => $day, 'from' => $l->from]); @endphp
            <li @class(['card flex flex-wrap items-center justify-between gap-3', 'text-gray-500' => $l->off, 'border-emerald-300' => $s?->isHeld()])>
                <div class="min-w-0"><p class="font-semibold">{{ $l->group->label() }}</p><p class="text-sm text-gray-600">{{ implode(' · ', array_filter([Lessons::span($l->from, $l->until), Lessons::roomText($l->room), $l->teacher?->name])) }}@if (! $l->planned) · {{ __('edu_days.extra') }}@endif</p>
                    <p @class(['mt-1 text-sm', 'text-emerald-800' => $s?->isHeld(), 'text-amber-800' => $s === null && ! $l->off])>@if ($l->off){{ __('edu_days.off', ['why' => $l->why]) }}@elseif ($s === null){{ __('edu_days.open') }}@elseif (! $s->isHeld()){{ __('edu_days.not_held', ['why' => __('edu_days.why.'.$s->why)]) }}@elseif ($s->taken_at === null){{ __('edu_days.held_only') }}@else{{ __('edu_days.came', ['all' => Display::number($s->presences_count), 'came' => Display::number($s->came_count)]) }}@endif</p></div>
                @if (! $l->off)@if ($s === null && $record)<a href="{{ $at }}" class="btn-primary">{{ __('edu_days.buttons.take') }}</a>@elseif ($s !== null)<a href="{{ $at }}" class="btn-secondary">{{ __('edu_days.buttons.'.($record ? 'change' : 'see')) }}</a>@endif @endif
            </li>@endforeach</ul>
    @endif

    @if ($missing !== null && $missing->isNotEmpty())
        <section class="card mt-5 max-w-2xl"><h2 class="font-semibold">{{ __('edu_days.missing.title') }}</h2><p class="mt-1 text-sm text-gray-600">{{ __('edu_days.missing.help', ['n' => Display::number(DaySettings::get('in_a_row'))]) }}</p>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($missing as $m)<li class="flex flex-wrap justify-between gap-2 py-2"><span>@if ($names)<a href="{{ route('panel.coaching_students.show', $m->student) }}" class="underline">{{ $m->student->label() }}</a>@else{{ Attendance::who($m->student, false) }}@endif<span class="block text-gray-600">{{ $m->student->current->map(fn ($e) => $e->group->label())->implode(', ') }}</span></span><span class="text-gray-700">{{ __('edu_days.missing.line', ['n' => Display::number($m->days), 'day' => Display::date(CarbonImmutable::parse($m->last))]) }}</span></li>@endforeach</ul></section>
    @endif
</x-layouts.panel>
