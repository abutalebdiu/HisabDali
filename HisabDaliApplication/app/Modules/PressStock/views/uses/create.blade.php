{{-- M46.04 What the job used (/panel/press_stock/uses/create?job=…). The sheets of the estimate stand there as a start. Needs $job, $beside, $rows, $like, $stores, $today, $key, $first, $own. Added by hand (batch 29). --}}
@php
    use App\Modules\PressStock\Support\PackQty; use App\Support\Display;
    $more = array_slice($rows, $first, null, true); $moreOpen = collect(array_keys($more))->contains(fn ($i) => filled(old("rows.$i.qty")) || filled(old("rows.$i.packs")) || $errors->has("rows.$i.*"));
@endphp
<x-layouts.panel :title="__('press_stock.use_button')">
    <p class="mb-2 text-sm">@allowed('service.press.job.view')<a href="{{ route('panel.press_jobs.show', $job) }}" class="btn-link !px-0">← {{ $job->number() }}</a>@else<a href="{{ route('panel.press_stock.index') }}" class="btn-link !px-0">← {{ __('press_stock.title') }}</a>@endallowed</p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('press_stock.use_button') }}</h1>
    <p class="mb-3 text-gray-700">{{ $job->number() }} · {{ $job->name }} · {{ $job->customer_name }}</p>
    <form method="POST" action="{{ route('panel.press_stock.uses.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="job_id" value="{{ $job->getKey() }}">
        @foreach (['form', 'rows', 'job_id'] as $field)@error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
        @if ($rows === [])<p class="text-sm text-gray-700">{{ __('press_stock.form.no_stock') }} <a href="{{ route('panel.press_stock.index') }}" class="underline">{{ __('press_stock.title') }}</a></p>
        @else
            <p class="text-sm text-gray-600">{{ __(collect($rows)->contains(fn ($r) => $r['planned']) && ! $like ? 'press_stock.form.from_estimate' : 'press_stock.form.type') }}</p>
            <ul class="divide-y divide-gray-100">@foreach (array_slice($rows, 0, $first, true) as $i => $r)@include('press_stock::partials.use_box')@endforeach</ul>
            @if ($more !== [])<details @if ($moreOpen) open @endif><summary class="cursor-pointer font-medium text-emerald-700">+ {{ __('press_stock.form.more', ['n' => Display::number(count($more))]) }}</summary><ul class="divide-y divide-gray-100">@foreach ($more as $i => $r)@include('press_stock::partials.use_box')@endforeach</ul></details>@endif
        @endif
        @if (count($stores) > 1)<x-form.select name="store_id" :label="__('press_stock.fields.store_id')" :options="$stores" :value="$like?->store_id ?? array_key_first($stores)" />@endif
        <x-form.date name="day" :label="__('press_stock.fields.day')" :value="$like?->day->toDateString() ?? $today" :max="$today" required />
        <details @if ($own || filled(old('own_words')) || filled(old('note')) || $like?->own_words || $like?->note || $errors->hasAny(['own_words', 'note'])) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('press_stock.form.details') }}</summary>
            <div class="mt-2 space-y-3"><x-form.text name="own_words" :label="__('press_stock.fields.own_words')" :value="$like?->own_words" maxlength="200" :help="__('press_stock.form.own_help')" /><x-form.text name="note" :label="__('press_stock.fields.note')" :value="$like?->note" maxlength="200" /></div></details>
        <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('press_stock.form.save') }}</button>
    </form>
</x-layouts.panel>
