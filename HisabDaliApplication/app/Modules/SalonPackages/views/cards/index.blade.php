{{-- M42.03 Membership cards (/panel/salon_packages/cards). The search box takes a scanned number. Needs $rows, $show, $filters, $words, $takenOff. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('salon_packages.cards.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_packages.cards.title') }}</h1>
        @allowed('service.salon.package.sell')<a href="{{ route('panel.salon_packages.sell') }}" class="btn-primary">{{ __('salon_packages.sell') }}</a>@endallowed
    </div>
    @include('salon_packages::partials.nav', ['at' => 'cards'])
    <p class="mb-3 text-sm text-gray-700">{{ __('salon_packages.cards.taken_off', ['sum' => Money::show($takenOff)]) }}</p>
    <form method="GET" action="{{ route('panel.salon_packages.cards.index') }}" class="mb-3 flex gap-2" role="search">
        <input type="hidden" name="show" value="{{ $show }}">
        <input type="search" name="q" value="{{ $words }}" maxlength="60" class="input sm:max-w-xs" placeholder="{{ __('salon_packages.search_card') }}" aria-label="{{ __('salon_packages.search_card') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    <nav class="mb-3 flex flex-wrap gap-2 text-sm">
        @foreach ($filters as $key)
            <a href="{{ route('panel.salon_packages.cards.index', array_filter(['show' => $key, 'q' => $words])) }}" @if ($show === $key) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $show === $key, 'border-gray-200 bg-white text-gray-700' => $show !== $key])>{{ __('salon_packages.filters.'.$key) }}</a>
        @endforeach
    </nav>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('salon_packages.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 p-0">
            @foreach ($rows as $card)
                <li><a href="{{ route('panel.salon_packages.cards.show', $card) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span><span class="font-medium">{{ $card->party->name }}</span><span class="block text-sm text-gray-700">{{ $card->terms->last()?->label() }}</span></span>
                    <span class="shrink-0 text-right text-sm"><span class="block tabular-nums">{{ Display::digits($card->number) }}</span><span class="block text-xs text-gray-600">{{ $card->endsOn() ? __('salon_packages.cards.till', ['date' => Display::date($card->endsOn())]) : __('salon_packages.states.'.$card->standing()) }}</span></span></a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
