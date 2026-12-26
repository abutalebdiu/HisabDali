{{-- M63.01 The numbers of a sale that went out without them, and which piece came back. Needs $sale, $lines (Missing::ofSale), $backs (SerialBook::backOpen), $stock. Written by hand (batch 38). --}}
@php use App\Support\Display; $goods = \App\Modules\PhoneGoods\Models\PhoneGood::query()->whereIn('item_id', array_map(fn ($r) => $r['line']->item_id, $lines))->get()->keyBy('item_id'); @endphp
<x-layouts.panel :title="__('serials.write')">
    <a href="{{ route('panel.sales.show', $sale) }}" class="btn-link !px-0">← {{ $sale->number }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('serials.write') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('serials.of_sale', ['number' => $sale->number, 'day' => Display::date($sale->voucher_date)]) }}</p>
    @if ($lines === [] && $backs === [])<p class="card max-w-2xl text-gray-600">{{ __('serials.sale_none') }}</p>@endif
    @foreach ($lines as $lineId => $row)
        @php $good = $goods[$row['line']->item_id]; @endphp
        <section class="card mb-4 max-w-2xl space-y-3" data-line>
            <div class="flex flex-wrap items-start justify-between gap-2"><h2 class="font-semibold">{{ $row['line']->item?->name }}</h2><span class="rounded-full bg-amber-100 px-3 py-1 text-sm text-amber-900">{{ __('serials.still', ['n' => Display::number($row['missing']), 'of' => Display::number((int) $row['line']->qty_base)]) }}</span></div>
            @include('serials::partials.write', ['action' => route('panel.serials.sale.save', [$sale, $lineId]), 'good' => ['kind' => $good->number_kind, 'two' => $good->two_numbers], 'missing' => $row['missing']])
            @if ($stock->has($row['line']->item_id))<details class="text-sm"><summary class="cursor-pointer text-emerald-700">{{ __('serials.in_shop') }}</summary><ul class="mt-2 grid gap-x-4 font-mono sm:grid-cols-2">@foreach ($stock[$row['line']->item_id] as $unit)<li>{{ $unit->label() }}</li>@endforeach</ul></details>@endif
        </section>
    @endforeach
    @foreach ($backs as $lineId => $back)
        <form method="POST" action="{{ route('panel.serials.sale.back', [$sale, $lineId]) }}" class="card mb-4 max-w-2xl space-y-3">
            @csrf
            <h2 class="font-semibold">{{ $back['line']->item?->name }}</h2>
            <p class="text-sm">{{ __('serials.back_which', ['n' => Display::number($back['count'])]) }}</p>
            <div class="grid gap-1 sm:grid-cols-2">@foreach ($back['units'] as $unit)<label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="serials[]" value="{{ $unit->id }}" class="size-5"><span class="font-mono">{{ $unit->label() }}</span></label>@endforeach</div>
            @error('serials')<p class="error">{{ $message }}</p>@enderror
            <button type="submit" class="btn-primary">{{ __('serials.back_save') }}</button>
        </form>
    @endforeach
</x-layouts.panel>
