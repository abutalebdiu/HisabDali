{{-- M47.01 The week of everybody, approved person by person (/panel/free_time/all?week=…). Needs $week, $groups, $projects, $people, $today, $formKey. Added by hand (batch 29). --}}
@php use App\Modules\FreeTime\Support\Minutes; @endphp
<x-layouts.panel :title="__('free_time.all.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_time.index') }}" class="btn-link !px-0">← {{ __('free_time.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_time.all.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('free_time.all.intro') }}</p>
    @error('time')<p class="error mb-2">{{ $message }}</p>@enderror
    <div class="mb-4">@include('free_time::partials.week', ['to' => 'panel.free_time.all'])</div>
    @if ($groups->isEmpty())<p class="card text-gray-600">{{ __('free_time.all.none') }}</p>@endif
    <div class="grid gap-4 lg:grid-cols-2">@foreach ($groups as $who => $rows)
        @php $waiting = (int) $rows->whereNull('approved_at')->sum('minutes'); @endphp
        <section class="card"><div class="flex flex-wrap items-start justify-between gap-2"><div><h2 class="font-semibold">{{ $rows->first()->person_name }}</h2><p class="text-sm tabular-nums">{{ Minutes::show((int) $rows->sum('minutes')) }}@if ($waiting > 0) · <span class="text-amber-800">{{ __('free_time.all.waiting', ['time' => Minutes::show($waiting)]) }}</span>@endif</p></div>
            <form method="POST" action="{{ route('panel.free_time.approve') }}">@csrf<input type="hidden" name="who" value="{{ $who }}"><input type="hidden" name="week" value="{{ $week->from }}"><input type="hidden" name="approve" value="{{ $waiting > 0 ? 1 : 0 }}"><button type="submit" class="{{ $waiting > 0 ? 'btn-primary' : 'btn-link' }}">{{ __('free_time.all.'.($waiting > 0 ? 'approve' : 'unapprove')) }}</button></form></div>
            <ul class="mt-2 divide-y divide-gray-100">@foreach ($rows as $time)@include('free_time::partials.row', ['day' => true])@endforeach</ul></section>@endforeach</div>
    @if ($projects !== [])<details class="card mt-4 max-w-2xl" @if ($errors->hasAny(['hours', 'on_day', 'project_id', 'words', 'person'])) open @endif><summary class="cursor-pointer font-semibold">+ {{ __('free_time.all.write_for') }}</summary>
        <form method="POST" action="{{ route('panel.free_time.store') }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $formKey }}"><x-form.select name="person" :label="__('free_time.fields.person')" :options="$people" required />@include('free_time::partials.fields', ['time' => null, 'picked' => null])<button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></details>@endif
</x-layouts.panel>
