{{-- M66.01 What was sold of the books by class or by publisher, with what is left. Needs $period, $by, $lines, $costs, $formats. Written by hand (batch 39). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $days = ['period' => $period->preset] + ($period->preset === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []); @endphp
<x-layouts.panel :title="__('book_goods.sold.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('book_goods.sold.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('book_goods.sold.help') }}</p>
    @include('book_goods::partials.nav', ['at' => 'sold'])
    <p class="mb-3 flex flex-wrap gap-2 text-sm print:hidden">@foreach (['class_key', 'publisher'] as $what)<a href="{{ route('panel.book_goods.sold', $days + ['by' => $what]) }}" @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $by === $what, 'border-gray-200 bg-white text-gray-600' => $by !== $what])>{{ __('book_goods.sold.by.'.$what) }}</a>@endforeach
        <a href="{{ route('panel.small_goods.sold') }}" class="btn-link">{{ __('small_goods.sold.title') }}</a></p>
    @include('book_goods::partials.period', ['route' => 'panel.book_goods.sold', 'keep' => ['by' => $by]])
    @if ($lines === [])
        <p class="card text-gray-600">{{ __('book_goods.sold.none') }}</p>
    @else
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.book_goods.sold', $days + ['by' => $by, 'export' => $f])])
        <ul class="card max-w-3xl divide-y divide-gray-100 text-sm">@foreach ($lines as $line)<li class="flex justify-between gap-3 py-2"><span><span class="block font-medium">{{ $line['word'] }}</span><span class="text-gray-600">{{ __('book_goods.sold.line', ['titles' => Display::number($line['titles']), 'sold' => Display::quantity($line['qty']), 'left' => Display::quantity($line['left'])]) }}</span></span><span class="text-right"><span class="block font-medium">{{ Money::show($line['paisa']) }}</span>@if ($costs && $line['worth'] > 0)<span class="block text-xs text-gray-600">{{ __('book_goods.worth') }} {{ Money::show($line['worth']) }}</span>@endif</span></li>@endforeach
            <li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __('book_goods.total') }}</span><span>{{ Money::show((int) array_sum(array_column($lines, 'paisa'))) }}</span></li></ul>
    @endif
</x-layouts.panel>
