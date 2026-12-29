{{-- M75.03 The book of days of a tutor: a day with two big buttons, the week, an extra day, this month by place (/panel/tutor_days). Written by hand (batch 44). Needs what TutorDayController::index() gives. --}}
@php
    use App\Modules\EduBatches\Support\Lessons; use App\Support\Display; use Carbon\CarbonImmutable; use Illuminate\Support\Str; $t = fn (string $k, array $v = []) => __('edu_days.tutor.'.$k, $v); $d = CarbonImmutable::parse($day); $first = CarbonImmutable::parse(array_key_first($week));
@endphp
<x-layouts.panel :title="$t('title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $t('title') }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ $t('intro') }}</p>
    @foreach (['form', 'day', 'from', 'until', 'why', 'group', 'state', 'session'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <h2 class="mb-2 font-semibold">{{ $day === $today ? $t('today').', ' : '' }}{{ __('coaching_batches.weekdays.'.Lessons::weekday($day)) }}, {{ Display::date($d) }}</h2>
    @if ($lessons->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $places->isEmpty() ? $t('no_places') : $t('none') }}</p>
    @else<ul class="max-w-2xl space-y-3">@foreach ($lessons as $l)@include('edu_days::partials.tutor_lesson', ['key' => (string) Str::uuid()])@endforeach</ul>@endif

    <nav class="mt-5 max-w-2xl" aria-label="{{ $t('week') }}">
        <div class="grid grid-cols-7 gap-1 text-center text-xs">@foreach ($week as $on => $list)@php $open = $list->contains(fn ($l) => $l->session === null && ! $l->off) && $on <= $today; $done = $list->contains(fn ($l) => $l->session?->isHeld()); @endphp
            @if ($on <= $today)<a href="{{ route('panel.tutor_days.index', ['day' => $on]) }}" @if ($on === $day) aria-current="date" @endif @class(['rounded-lg border px-1 py-2', 'border-emerald-600 bg-emerald-50' => $on === $day, 'border-gray-200 bg-white' => $on !== $day])>@else<span class="rounded-lg border border-gray-100 px-1 py-2 text-gray-500">@endif
                <span class="block">{{ __('coaching_batches.weekdays.'.Lessons::weekday($on)) }}</span><span class="block text-base font-medium">{{ Display::number(CarbonImmutable::parse($on)->day) }}</span><span class="block" aria-hidden="true">{{ $open ? $t('marks.planned') : ($done ? $t('marks.held') : ($list->contains(fn ($l) => $l->session !== null) ? $t('marks.missed') : ' ')) }}</span>
            @if ($on <= $today)</a>@else</span>@endif @endforeach</div>
        <p class="mt-2 flex justify-between text-sm"><a href="{{ route('panel.tutor_days.index', ['day' => $first->subDay()->toDateString()]) }}" class="btn-link !px-0">← {{ $t('week_before') }}</a>@if ($first->addWeek()->toDateString() <= $today)<a href="{{ route('panel.tutor_days.index', ['day' => min($today, $first->addDays(13)->toDateString())]) }}" class="btn-link !px-0">{{ $t('week_after') }} →</a>@endif</p>
    </nav>

    @if ($record && $places->isNotEmpty())
        <details class="card mt-4 max-w-2xl" @if ($errors->hasAny(['from', 'until', 'group']) || old('extra')) open @endif><summary class="cursor-pointer font-medium">+ {{ $t('extra') }}</summary>
            <form method="POST" action="{{ route('panel.tutor_days.store') }}" class="mt-3 max-w-md space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="extra" value="1"><input type="hidden" name="state" value="held">
                <p class="text-sm text-gray-600">{{ $t('extra_help') }}</p>
                <x-form.select name="group" :label="$t('place')" :options="$places->mapWithKeys(fn ($p) => [(string) $p->group_id => $p->name()])->all()" :value="(string) $places->first()->group_id" required />
                <x-form.date name="day" :label="__('edu_days.fields.day')" :value="$day" required />
                <div class="grid grid-cols-2 gap-3">@foreach (['from', 'until'] as $f)<div><label for="{{ $f }}" class="label">{{ __('edu_days.fields.'.$f) }}</label><input type="time" id="{{ $f }}" name="{{ $f }}" value="{{ is_string(old($f)) ? old($f) : '' }}" class="input"></div>@endforeach</div>
                <button type="submit" class="btn-primary w-full sm:w-auto">{{ $t('extra_do') }}</button></form></details>
    @endif

    @if ($places->isNotEmpty())
        <section class="card mt-4 max-w-2xl"><h2 class="font-semibold">{{ $t('months') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($places as $p)@php $c = $counts[(string) $p->group_id]; @endphp<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span><span class="block font-medium">{{ $p->name() }}</span><span class="text-gray-600">{{ implode(', ', array_filter([$t('months_line', ['held' => Display::number($c['held']), 'missed' => Display::number($c['missed'])]), $c['extra'] > 0 ? $t('months_extra', ['n' => Display::number($c['extra'])]) : null, $c['open'] > 0 ? $t('months_open', ['n' => Display::number($c['open'])]) : null])) }}</span></span><a href="{{ route('panel.tutor_days.month', ['group' => $p->group_id]) }}" class="btn-secondary">{{ $t('to_month') }}</a></li>@endforeach</ul></section>
    @endif
</x-layouts.panel>
