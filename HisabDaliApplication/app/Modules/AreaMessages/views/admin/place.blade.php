{{-- M22.05 Step one: where the message goes. Down the tree of places, or by a word. Needs $at, $below, $found, $words, $message. Added by hand (batch 18). --}}
@php
    $keep = $message === null ? [] : ['message' => $message->id];
    $use = fn (string $place) => $message === null ? route('admin.area_messages.create', ['place' => $place]) : route('admin.area_messages.edit', [$message, 'place' => $place]);
    $key = fn ($place) => $place->level().':'.$place->getKey();
@endphp
<x-layouts.admin :title="__('area_messages.nav.create')">
    @include('area_messages::partials.nav', ['active' => 'create'])
    <h1 class="text-xl font-semibold">{{ __('area_messages.place.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('area_messages.place.help') }}</p>

    <form method="GET" action="{{ route('admin.area_messages.place') }}" class="mb-4 flex gap-2" role="search">
        @if ($message)<input type="hidden" name="message" value="{{ $message->id }}">@endif
        <input type="search" name="q" value="{{ $words }}" placeholder="{{ __('area_messages.place.search') }}" class="input max-w-sm" aria-label="{{ __('area_messages.place.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($found !== null)
        <section class="card mb-4">
            @if ($found->isEmpty())<p class="text-sm text-gray-600">{{ __('area_messages.place.none') }}</p>@endif
            <ul class="divide-y divide-gray-100">
                @foreach ($found as $place)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"><span>{{ $place->displayLabel() }} <span class="text-gray-500">({{ __('locations.levels.'.$place->level()) }})</span></span><a href="{{ $use($key($place)) }}" class="btn-link">{{ __('area_messages.place.use') }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="card">
        @if ($at === null)
            <p class="mb-3 flex flex-wrap items-center justify-between gap-2"><span class="font-medium">{{ __('area_messages.country') }}</span><a href="{{ $use('country') }}" class="btn-secondary">{{ __('area_messages.place.use') }}</a></p>
        @else
            <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('area_messages.place.title') }}">
                <a href="{{ route('admin.area_messages.place', $keep) }}" class="text-indigo-700 hover:underline">{{ __('area_messages.country') }}</a>
                @foreach ($at->ancestors() as $up)<span aria-hidden="true">›</span> <a href="{{ route('admin.area_messages.place', ['at' => $key($up)] + $keep) }}" class="text-indigo-700 hover:underline">{{ $up->label() }}</a>@endforeach
            </nav>
            <p class="mb-3 flex flex-wrap items-center justify-between gap-2"><span class="font-medium">{{ $at->label() }} <span class="font-normal text-gray-500">({{ __('locations.levels.'.$at->level()) }})</span></span><a href="{{ $use($key($at)) }}" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('area_messages.place.use_all') }}</a></p>
            @if ($at->level() === 'union')<p class="help">{{ __('area_messages.place.union_note') }}</p>@endif
        @endif
        <ul class="grid gap-1 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($below as $place)
                <li><a href="{{ route('admin.area_messages.place', ['at' => $key($place)] + $keep) }}" class="block rounded-lg px-3 py-2 text-sm hover:bg-gray-50">{{ $place->label() }} ›</a></li>
            @endforeach
        </ul>
    </section>
</x-layouts.admin>
