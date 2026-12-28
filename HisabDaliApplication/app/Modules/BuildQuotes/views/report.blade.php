{{-- M64.05 Quotations for big orders in some days. Written by hand (batch 39). Needs $period, $f, $formats. --}}
@php use App\Modules\BuildQuotes\Support\QuoteBook; use App\Modules\BuildQuotes\Support\QuoteReport; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('build_quotes.report.title')">
    <a href="{{ route('panel.build_quotes.index') }}" class="btn-link !px-0">← {{ __('build_quotes.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('build_quotes.report.title') }}</h1>
    @include('site_credits::partials.period', ['to' => 'panel.build_quotes.report', 'keep' => []])
    <div class="mb-4 grid max-w-4xl gap-3 sm:grid-cols-3">@foreach (['given', 'won', 'lost'] as $k)<div class="card"><p class="text-sm text-gray-600">{{ __('build_quotes.report.'.$k) }}</p><p class="text-lg font-semibold">{{ Display::number($f[$k]) }}</p><p class="text-sm">{{ Money::show($f[$k.'_sum']) }}</p></div>@endforeach</div>
    @if ($f['rows']->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ __('build_quotes.report.none') }}</p>
    @else
        <ul class="card max-w-4xl divide-y divide-gray-100 !py-1 text-sm">
            @foreach ($f['rows'] as $r)<li class="flex items-start justify-between gap-3 py-2.5"><span class="min-w-0"><a href="{{ route('panel.build_quotes.show', $r->id) }}" class="font-medium underline decoration-gray-300">{{ $r->quotation->customerName() }}</a><span class="block text-gray-600">{{ implode(' · ', array_filter([Display::date($r->quotation->quote_date), $r->quotation->displayNumber(), $r->work, $r->site?->name])) }}</span>
                @if (QuoteBook::group($r->quotation) === 'lost' && $r->quotation->status_reason)<span class="block text-gray-600">{{ $r->quotation->status_reason }}</span>@endif</span>
                <span class="shrink-0 text-right"><span class="block font-medium">{{ Money::show($r->quotation->grandPaisa()) }}</span><span class="text-gray-600">{{ QuoteReport::state($r) }}</span></span></li>@endforeach
        </ul>
        @include('livestock_books::partials.formats', ['url' => fn (string $x) => route('panel.build_quotes.report', $period->query() + ['export' => $x])])
    @endif
</x-layouts.panel>
