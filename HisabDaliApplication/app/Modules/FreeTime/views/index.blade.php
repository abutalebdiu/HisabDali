{{-- M47.01 My clock and my week (/panel/free_time?week=…&project=…). Needs $clock, $week, $times, $projects, $picked, $today, $formKey. Added by hand (batch 29). --}}
@php use App\Modules\FreeTime\Support\Minutes; use App\Support\Display; $at = $clock?->started_at->timezone('Asia/Dhaka'); $since = $at === null ? '' : __('free_time.clock.day_time', ['date' => Display::date($at), 'time' => Display::digits($at->format('g:i A'))]); @endphp
<x-layouts.panel :title="__('free_time.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_time.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('free_time.intro') }}</p></div>
        @allowed('service.freelance.time.manage')<a href="{{ route('panel.free_time.all') }}" class="btn-secondary">{{ __('free_time.all.open') }}</a>@endallowed</div>
    @include('free_projects::partials.nav', ['at' => 'time'])
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card" id="clock"><h2 class="font-semibold">{{ __('free_time.clock.title') }}</h2>
            @if ($clock)
                <p class="mt-2 text-lg font-semibold">{{ $clock->project->label() }}</p>
                @if ($clock->isForgotten())<p class="mt-1 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="note">{{ __('free_time.clock.forgotten', ['time' => $since]) }}</p>
                @else<p class="mt-1 text-gray-700">{{ __('free_time.clock.running', ['time' => $since, 'long' => Minutes::show($clock->minutes())]) }}</p>@endif
                <form method="POST" action="{{ route('panel.free_time.clock.stop') }}" class="mt-3 space-y-3" novalidate>@csrf
                    @if ($clock->isForgotten() || $errors->has('hours') || $errors->has('clock_hours'))<x-form.text name="clock_hours" :label="__('free_time.fields.hours')" maxlength="40" :help="__('free_time.help.hours')" required />@error('hours')<p class="error">{{ $message }}</p>@enderror @endif
                    <x-form.text name="clock_words" :label="__('free_time.fields.words')" :value="$clock->words" maxlength="300" />
                    <button type="submit" class="btn-primary w-full !py-3">{{ __('free_time.clock.stop') }}</button></form>
                <form method="POST" action="{{ route('panel.free_time.clock.drop') }}" class="mt-2">@csrf<button type="submit" class="btn-link text-red-700">{{ __('free_time.clock.drop') }}</button></form>
            @elseif ($projects === [])<p class="mt-2 text-sm text-gray-600">{{ __('free_time.no_projects') }}</p>
            @else<form method="POST" action="{{ route('panel.free_time.clock.start') }}" class="mt-2 space-y-3" novalidate>@csrf
                <x-form.select name="clock_project" :label="__('free_time.fields.project_id')" :options="$projects" :value="$picked" required /><x-form.text name="clock_words" :label="__('free_time.fields.words')" maxlength="300" />
                <x-form.checkbox name="clock_billable" :label="__('free_time.fields.billable')" :checked="true" />
                <button type="submit" class="btn-primary w-full !py-3">{{ __('free_time.clock.start') }}</button><p class="help">{{ __('free_time.clock.help') }}</p></form>@endif
        </section>
        <section class="card"><details @if ($clock === null || $errors->hasAny(['hours', 'on_day', 'project_id', 'words'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('free_time.type') }}</summary>
            @if ($projects === [])<p class="mt-2 text-sm text-gray-600">{{ __('free_time.no_projects') }}</p>
            @else<form method="POST" action="{{ route('panel.free_time.store') }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $formKey }}">@include('free_time::partials.fields', ['time' => null])<button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('ui.save') }}</button></form>@endif</details></section>
    </div>
    <section class="card mt-4"><h2 class="mb-2 font-semibold">{{ __('free_time.week.mine') }}</h2>@include('free_time::partials.week', ['to' => 'panel.free_time.index'])
        @if ($times->isEmpty())<p class="mt-3 text-sm text-gray-600">{{ __('free_time.week.none') }}</p>
        @else<p class="mt-3 text-sm">{{ __('free_time.week.sum') }}: <span class="font-semibold tabular-nums">{{ Minutes::show((int) $times->sum('minutes')) }}</span> · {{ __('free_time.week.billable') }}: <span class="font-semibold tabular-nums">{{ Minutes::show((int) $times->where('billable', true)->sum('minutes')) }}</span></p>
            @foreach ($times->groupBy(fn ($t) => $t->on_day->toDateString()) as $rows)<h3 class="mt-3 flex justify-between border-b border-gray-200 pb-1 text-sm font-medium"><span>{{ Display::date($rows->first()->on_day) }}</span><span class="tabular-nums">{{ Minutes::short((int) $rows->sum('minutes')) }}</span></h3><ul class="divide-y divide-gray-100">@foreach ($rows as $time)@include('free_time::partials.row', ['day' => false])@endforeach</ul>@endforeach @endif
    </section>
</x-layouts.panel>
