{{-- M74.01 The lessons of one day by the clock; the whole centre closed on that day. Written by hand (batch 43). Needs $day, $today, $lessons, $closed (why, or null), $mayManage. --}}
@php use App\Modules\EduBatches\Support\Lessons; use App\Support\Display; use Carbon\CarbonImmutable; $d = CarbonImmutable::parse($day); $title = $day === $today ? __('coaching_batches.today_title') : __('coaching_batches.day_title', ['day' => Display::date($d)]); @endphp
<x-layouts.panel :title="$title">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @include('edu_batches::partials.nav', ['at' => 'today'])
    <div class="mb-3 flex max-w-2xl flex-wrap items-center justify-between gap-2 text-sm">
        <a class="btn-secondary" href="{{ route('panel.coaching_batches.today', ['day' => $d->subDay()->toDateString()]) }}">← {{ __('coaching_batches.buttons.day_before') }}</a>
        <span class="font-medium">{{ __('coaching_batches.weekdays.'.Lessons::weekday($day)) }}, {{ Display::date($d) }}</span>
        <a class="btn-secondary" href="{{ route('panel.coaching_batches.today', ['day' => $d->addDay()->toDateString()]) }}">{{ __('coaching_batches.buttons.day_after') }} →</a>
    </div>
    @if ($closed !== null)<p class="card mb-3 max-w-2xl border-amber-300">{{ __('coaching_batches.closed_line', ['why' => $closed]) }}</p>@endif
    @if ($lessons->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('coaching_batches.none.day') }}</p>
    @else<ul class="card max-w-2xl divide-y divide-gray-100 !p-0">@foreach ($lessons as $l)<li class="px-4 py-3">@include('edu_batches::partials.lesson', ['l' => $l, 'manage' => $mayManage && $closed === null])</li>@endforeach</ul>@endif

    @if ($mayManage)
        @if ($closed !== null)<form method="POST" action="{{ route('panel.coaching_batches.opened') }}" class="mt-4">@csrf<input type="hidden" name="day" value="{{ $day }}"><button type="submit" class="btn-secondary">{{ __('coaching_batches.buttons.open_day') }}</button></form>
        @else<details class="card mt-4 max-w-2xl" @if ($errors->any()) open @endif><summary class="cursor-pointer font-medium">{{ __('coaching_batches.buttons.close_day') }}</summary>
            <form method="POST" action="{{ route('panel.coaching_batches.closed') }}" class="mt-3 max-w-md space-y-3" novalidate>@csrf<x-form.date name="day" :label="__('coaching_batches.fields.day')" :value="$day" required /><x-form.text name="why" :label="__('coaching_batches.fields.why')" :help="__('coaching_batches.help.why')" maxlength="120" required /><button type="submit" class="btn-primary">{{ __('coaching_batches.buttons.save') }}</button></form></details>@endif
    @endif
</x-layouts.panel>
