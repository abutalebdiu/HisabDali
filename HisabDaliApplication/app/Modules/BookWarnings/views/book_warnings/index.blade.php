{{--
    M36.06 What looks unusual in the books (/panel/book_warnings?topic=…&show=done). Added by hand (batch 24).
    Needs $business, $warnings (a page of BookWarning, WarningText::load done), $topics the person sees, $topic, $done, $last (the last look), $off (topics the business switched off).
--}}
@php
    use App\Support\Access\Access; use App\Support\Display;
    $manage = Access::allows('core.report.warning.manage');
    $go = fn (array $q) => route('panel.book_warnings.index', array_filter($q + ['topic' => $topic, 'show' => $done ? 'done' : null]));
    $chip = fn (bool $on) => 'shrink-0 rounded-lg border px-3 py-1.5 '.($on ? 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' : 'border-gray-200 bg-white text-gray-700');
@endphp
<x-layouts.panel :title="__('book_warnings.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold sm:text-2xl">{{ __('book_warnings.title') }}</h1>
            <p class="max-w-2xl text-sm text-gray-600">{{ __('book_warnings.intro') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('panel.book_warnings.look') }}">@csrf<button type="submit" class="btn-primary">{{ __('book_warnings.look') }}</button></form>
            @if ($manage)<a href="{{ route('panel.book_warnings.settings') }}" class="btn-secondary">{{ __('book_warnings.settings.short') }}</a>@endif
        </div>
    </div>
    <p class="mb-3 text-xs text-gray-500">{{ $last ? __('book_warnings.last', ['day' => Display::date($last), 'time' => Display::digits($last->format('H:i'))]) : __('book_warnings.never') }}</p>

    <nav class="mb-2 flex flex-wrap gap-2 text-sm" aria-label="{{ __('book_warnings.show') }}">
        <a href="{{ $go(['show' => null]) }}" class="{{ $chip(! $done) }}" @if (! $done) aria-current="page" @endif>{{ __('book_warnings.tabs.open') }}</a>
        <a href="{{ $go(['show' => 'done']) }}" class="{{ $chip($done) }}" @if ($done) aria-current="page" @endif>{{ __('book_warnings.tabs.done') }}</a>
    </nav>
    @if (count($topics) > 1)
        <nav class="mb-3 flex gap-2 overflow-x-auto pb-1 text-sm" aria-label="{{ __('book_warnings.topic') }}">
            @foreach ([null, ...$topics] as $t)<a href="{{ $go(['topic' => $t]) }}" class="{{ $chip($topic === $t) }}" @if ($topic === $t) aria-current="page" @endif>{{ __($t === null ? 'book_warnings.all_topics' : 'book_warnings.topics.'.$t) }}</a>@endforeach
        </nav>
    @endif

    @if ($warnings->isEmpty())
        <section class="card">
            <h2 class="font-semibold">{{ __($topics === [] ? 'book_warnings.empty.none_title' : ($done ? 'book_warnings.empty.done_title' : 'book_warnings.empty.title')) }}</h2>
            @if ($topics === [])<p class="mt-1 text-sm text-gray-600">{{ __('book_warnings.empty.none') }}</p>
            @elseif (! $done)
                <p class="mt-1 text-sm text-gray-600">{{ __('book_warnings.empty.watched') }}</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-700">@foreach ($topics as $t)<li>{{ __('book_warnings.watched.'.$t) }}</li>@endforeach</ul>
            @endif
        </section>
    @else
        <ul class="space-y-3">
            @foreach ($warnings as $w)<li id="w-{{ $w->getKey() }}" class="card">@include('book_warnings::partials.warning', ['w' => $w, 'manage' => $manage])</li>@endforeach
        </ul>
        <div class="mt-4">{{ $warnings->links() }}</div>
    @endif

    <div class="mt-4 space-y-1 text-xs text-gray-500">
        <p>{{ __('book_warnings.how') }}</p>
        @if ($off !== [])<p>{{ __('book_warnings.off', ['list' => implode(', ', array_map(fn ($t) => __('book_warnings.topics.'.$t), $off))]) }}</p>@endif
    </div>
</x-layouts.panel>
