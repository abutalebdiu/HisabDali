{{-- M63.01 The numbers of a purchase, by good. Needs $purchase, $rows (Missing::ofPurchase), $units (by item). Written by hand (batch 38). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('serials.write')">
    <a href="{{ route('panel.purchases.show', $purchase) }}" class="btn-link !px-0">← {{ $purchase->number }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('serials.write') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('serials.of_purchase', ['number' => $purchase->number, 'day' => Display::date($purchase->voucher_date)]) }}</p>
    @if ($rows === [])<p class="card max-w-2xl text-gray-600">{{ __('serials.purchase_none') }}</p>@endif
    @foreach ($rows as $itemId => $row)
        <section class="card mb-4 max-w-2xl space-y-3">
            <div class="flex flex-wrap items-start justify-between gap-2"><h2 class="font-semibold">{{ $row['name'] }}</h2>
                <span @class(['rounded-full px-3 py-1 text-sm', 'bg-amber-100 text-amber-900' => $row['missing'] > 0, 'bg-emerald-100 text-emerald-800' => $row['missing'] === 0])>{{ $row['missing'] > 0 ? __('serials.still', ['n' => Display::number($row['missing']), 'of' => Display::number($row['bought'])]) : __('serials.all_written') }}</span></div>
            @if ($units->has($itemId))<ul class="grid gap-x-4 font-mono text-sm sm:grid-cols-2">@foreach ($units[$itemId] as $unit)<li><a href="{{ route('panel.serials.show', $unit) }}" class="hover:underline">{{ $unit->label() }}</a>@if ($unit->state !== 'in_stock') <span class="font-sans text-xs text-gray-600">({{ __('serials.states.'.$unit->state) }})</span>@endif</li>@endforeach</ul>@endif
            @if ($row['missing'] > 0)@include('serials::partials.write', ['action' => route('panel.serials.purchase.save', [$purchase, $itemId]), 'good' => $row, 'missing' => $row['missing']])@endif
        </section>
    @endforeach
</x-layouts.panel>
