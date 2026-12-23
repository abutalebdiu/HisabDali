{{-- M29.01 Tell a price, step 1: of what. Needs $subjects, $own, $left, $on. Added by hand (batch 25). --}}
<x-layouts.panel :title="__('market_prices.tell.title')">
    <a href="{{ route('panel.price_reports.index') }}" class="btn-link !px-0">← {{ __('market_prices.mine.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('market_prices.tell.title') }}</h1>
    @if (! $on || $left === 0)
        <p class="card mt-3 text-gray-700">{{ __($on ? 'market_prices.tell.none_left' : 'market_prices.errors.reports_off') }}</p>
    @elseif ($subjects->isEmpty())
        <p class="card mt-3 text-gray-700">{{ __('market_prices.tell.no_subjects') }}</p>
    @else
        <p class="mb-4 text-gray-600">{{ __('market_prices.tell.of_what') }}</p>
        @if ($errors->any())<p class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $errors->first() }}</p>@endif
        @foreach (['own' => $own, 'all' => $subjects->diff($own)] as $part => $list)
            @continue ($list->isEmpty())
            <section class="mb-5">
                @if ($own->isNotEmpty())<h2 class="mb-2 font-semibold">{{ __('market_prices.tell.'.$part) }}</h2>@endif
                <ul class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($list as $s)<li><a href="{{ route('panel.price_reports.create', ['subject' => $s->getKey()]) }}" class="block rounded-xl border border-gray-200 bg-white px-3 py-3 text-center font-medium hover:border-emerald-400 hover:bg-emerald-50">{{ $s->label() }}</a></li>@endforeach
                </ul>
            </section>
        @endforeach
    @endif
</x-layouts.panel>
