{{-- M64.04 Every price of one good since when, and how far it moved in a year. Written by hand (batch 39). Needs $item, $lines, $year, $costs, $build, $formats. --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\PriceChanges\Support\ChangeBook; @endphp
<x-layouts.panel :title="$item->name">
    <a href="{{ $build ? route('panel.build_goods.show', $item->id) : route('panel.price_changes.index') }}" class="btn-link !px-0">← {{ $build ? $item->name : __('price_changes.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('price_changes.good.title', ['name' => $item->name]) }}</h1>
    @if ($lines->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ __('price_changes.good.none') }}</p>
    @else
        @if ($year !== null && (($costs && $year['buy']) || $year['sell']))
            <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('price_changes.good.year', ['unit' => $year['unit']]) }}</h2>
                @foreach (array_filter([$costs ? 'buy' : null, 'sell']) as $of)@if ($year[$of])<p class="text-sm">{{ __('price_changes.columns.'.$of) }}: {{ Money::show($year[$of]['was']) }} → <span class="font-medium">{{ Money::show($year[$of]['now']) }}</span> ({{ ChangeBook::percent($year[$of]['was'], $year[$of]['now']) }})</p>@endif @endforeach</section>
        @endif
        <div class="max-w-3xl">@include('price_changes::partials.lines', ['by' => 'change'])
            @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.price_changes.report', ['item' => $item->id, 'period' => 'custom', 'from' => $lines->last()->change->holds_from->toDateString(), 'to' => max($lines->first()->change->holds_from->toDateString(), \App\Modules\PriceChanges\Support\PriceChanges::today()), 'export' => $f])])</div>
        <p class="help max-w-3xl">{{ __('price_changes.good.help') }}</p>
    @endif
</x-layouts.panel>
