{{-- M74.03 The attendance of a batch in a month. Written by hand (batch 44). Needs what SheetController::sheet() gives. --}}
@php use App\Modules\EduBatches\Support\Lessons; $with = $batch === null ? [] : ['group' => $batch->group_id, 'month' => $month]; @endphp
<x-layouts.panel :title="__('edu_days.sheet.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('edu_days.sheet.title') }}</h1>
    @include('edu_days::partials.nav', ['at' => 'sheet'])
    @if ($batch === null && $batches->isEmpty() && $month === substr(Lessons::today(), 0, 7))<p class="card max-w-2xl text-gray-600">{{ __('edu_days.none_batches') }}</p>
    @else
        <form method="GET" action="{{ route('panel.coaching_days.sheet') }}" class="mb-4 flex max-w-2xl flex-wrap items-end gap-3">
            <div class="min-w-40 flex-1"><label for="group" class="label">{{ __('edu_days.sheet.batch') }}</label><select id="group" name="group" class="input">@foreach ($batches->contains($batch) || $batch === null ? $batches : $batches->prepend($batch) as $b)<option value="{{ $b->group_id }}" @selected($batch?->is($b))>{{ $b->name() }}</option>@endforeach</select></div>
            <div><label for="month" class="label">{{ __('edu_days.sheet.month') }}</label><input type="month" id="month" name="month" value="{{ $month }}" max="{{ substr(Lessons::today(), 0, 7) }}" class="input"></div>
            <button type="submit" class="btn-secondary">{{ __('edu_days.buttons.show') }}</button></form>
        @if ($batch !== null)
            <h2 class="mb-2 font-semibold">{{ $batch->name() }}, {{ $month_words }}</h2>
            @if ($sessions->isEmpty() || $rows === [])<p class="card max-w-2xl text-gray-600">{{ __('edu_days.sheet.none') }}</p>
            @else<div class="card overflow-x-auto !p-0">@include('edu_days::partials.sheet', ['table' => 'w-full text-center text-sm [&_td]:border-t [&_td]:border-gray-100 [&_td]:px-2 [&_td]:py-2 [&_th]:px-2 [&_th]:py-2'])</div>@endif
            <div class="mt-3 max-w-2xl space-y-1 text-xs text-gray-600">@include('edu_days::partials.sheet_words')</div>
            @if ($sessions->isNotEmpty() && $rows !== [])<div class="mt-3 flex flex-wrap gap-2"><a href="{{ route('panel.coaching_days.sheet.print', $with) }}" class="btn-secondary">{{ __('edu_days.buttons.print') }}</a>@allowed('core.report.report.export')<a href="{{ route('panel.coaching_days.sheet.excel', $with) }}" class="btn-secondary">{{ __('edu_days.buttons.excel') }}</a>@endallowed</div>@endif
        @endif
    @endif
</x-layouts.panel>
