{{-- M66.04 The head of a season: name, days, buttons, tabs. Needs $season, $tab, $manage. Added by hand (batch 40). --}}
<a href="{{ route('panel.book_seasons.index') }}" class="btn-link !px-0 print:hidden">← {{ __('book_seasons.title') }}</a>
<div class="mb-3 mt-1 flex flex-wrap items-center justify-between gap-3">
    <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $season->name }}</h1><p class="flex items-center gap-2 text-sm text-gray-600">{{ $season->days() }} @include('book_seasons::partials.stage')</p>@if ($season->note)<p class="max-w-2xl text-sm">{{ $season->note }}</p>@endif</div>
    @if ($manage)
        <div class="flex flex-wrap items-center gap-2 print:hidden">
            @if ($season->isOpen())<a href="{{ route('panel.book_seasons.edit', $season) }}" class="btn-link">{{ __('ui.edit') }}</a>@endif
            <form method="POST" action="{{ route('panel.book_seasons.state', $season) }}">@csrf<input type="hidden" name="open" value="{{ $season->isOpen() ? 0 : 1 }}"><button type="submit" class="btn-secondary">{{ __($season->isOpen() ? 'book_seasons.close' : 'book_seasons.open_again') }}</button></form>
        </div>
    @endif
</div>
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden">
    @foreach (['plan', 'now', 'left'] as $t)<a href="{{ route('panel.book_seasons.show', [$season, 'tab' => $t]) }}" @if ($tab === $t) aria-current="page" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $tab === $t, 'border-gray-200 bg-white text-gray-600' => $tab !== $t])>{{ __('book_seasons.tabs.'.$t) }}</a>@endforeach
    <a href="{{ route('panel.book_seasons.to_buy', $season) }}" @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $tab === 'to_buy', 'border-gray-200 bg-white text-gray-600' => $tab !== 'to_buy'])>{{ __('book_seasons.buy.title') }}</a>
</nav>
