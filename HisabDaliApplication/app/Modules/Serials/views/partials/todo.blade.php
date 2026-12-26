{{-- M63.01 Papers whose numbers are still to be written. Needs $purchases (StockCount::purchases), $sales (Missing::ofSales). Written by hand (batch 38). --}}
@php use App\Support\Display; @endphp
@if ($purchases !== [] || $sales !== [])
    <section class="card mb-4 border-amber-300 bg-amber-50 text-sm">
        <h2 class="mb-2 font-semibold text-amber-900">{{ __('serials.todo') }}</h2>
        <ul class="divide-y divide-amber-200">
            @foreach ($purchases as $p)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span>{{ __('serials.todo_purchase', ['number' => $p['number'], 'day' => Display::date(\Carbon\CarbonImmutable::parse($p['day'])), 'n' => Display::number($p['missing'])]) }}</span><a href="{{ route('panel.serials.purchase', $p['id']) }}" class="btn-secondary">{{ __('serials.write') }}</a></li>@endforeach
            @foreach ($sales as $s)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span>{{ __('serials.todo_sale', ['number' => $s['number'], 'name' => $s['name'], 'n' => Display::number($s['missing'])]) }}</span><a href="{{ route('panel.serials.sale', $s['voucher_id']) }}" class="btn-secondary">{{ __('serials.write') }}</a></li>@endforeach
        </ul>
    </section>
@endif
