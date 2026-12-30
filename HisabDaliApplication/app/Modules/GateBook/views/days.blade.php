{{-- M50.06 The days that are kept, by flat and day. Needs $lines, $day, $flat, $places, $first, $today, $days, $me, $may. Added by hand (batch 51). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('gate_book.nav.days')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('gate_book.title') }}: {{ __('gate_book.nav.days') }}</h1>
    @include('gate_book::partials.nav', ['at' => 'days'])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('gate_book.list.kept', ['days' => Display::number($days)]) }}</p>
    <form method="GET" action="{{ route('panel.gate_book.days') }}" class="mb-4 flex max-w-3xl flex-wrap items-end gap-3">
        <div><label for="day" class="label">{{ __('gate_book.list.day') }}</label><input type="date" id="day" name="day" value="{{ $day }}" min="{{ $first }}" max="{{ $today }}" class="input"></div>
        <div><label for="flat" class="label">{{ __('gate_book.list.flat') }}</label><select id="flat" name="flat" class="input"><option value="">{{ __('gate_book.list.all') }}</option>@foreach ($places as $id => $name)<option value="{{ $id }}" @selected($flat === (string) $id)>{{ $name }}</option>@endforeach</select></div>
        <button type="submit" class="btn-secondary">{{ __('gate_book.list.look') }}</button>
        @if ($day || $flat)<a href="{{ route('panel.gate_book.days') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($day && $may['number'] && $lines->isNotEmpty())<p class="mb-3"><a href="{{ route('panel.gate_book.print', ['day' => $day]) }}" class="btn-secondary">{{ __('gate_book.list.print') }}</a></p>@endif
    @if ($lines->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('gate_book.list.days_none') }}</p>@else
        @foreach ($lines->groupBy(fn ($v) => $v->day->toDateString()) as $visits)
            <h2 class="mb-2 font-semibold">{{ Display::date($visits->first()->day) }}</h2>
            <ul class="card mb-4 max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($visits as $visit)@include('gate_book::partials.line', ['big' => false])@endforeach</ul>
        @endforeach
        <div class="mt-3">{{ $lines->links() }}</div>
    @endif
</x-layouts.panel>
