{{-- M43.01 What the order would come to, before it is saved. Needs $look (OrderForm::shown), $vat. Added by hand (batch 27). --}}
@php use App\Modules\LaundryPrices\Support\LaundryWords; use App\Modules\Ledger\Support\Money; use App\Support\Display; $row = 'flex justify-between gap-3'; @endphp
<section class="card mb-4 max-w-3xl border-emerald-300 bg-emerald-50" role="status">
    <h2 class="mb-1 font-semibold">{{ __('laundry_orders.figures.title') }}</h2>
    @error('express')<p class="mb-2 rounded-lg bg-amber-100 px-3 py-2 text-amber-900">{{ $message }}</p>@enderror
    <div class="space-y-1 text-sm">
        @foreach ($look['lines'] as $line)<p class="{{ $row }}"><span>{{ $line['name'] }} × {{ $line['qty'] }}</span><span>{{ Money::show($line['amount']) }}</span></p>@endforeach
        @if ($look['express_paisa'] > 0)<p class="{{ $row }} font-medium"><span>{{ __('laundry_orders.figures.express', ['rule' => $look['express_name']]) }}</span><span>{{ Money::show($look['express_paisa']) }}</span></p>@endif
        @if ($look['carry'] > 0)<p class="{{ $row }}"><span>{{ __('laundry_orders.figures.carry') }}</span><span>{{ Money::show($look['carry']) }}</span></p>@endif
        @if ($look['discount'] > 0)<p class="{{ $row }}"><span>{{ __('laundry_orders.figures.discount') }}</span><span>- {{ Money::show($look['discount']) }}</span></p>@endif
        <p class="{{ $row }} border-t border-emerald-200 pt-1 text-base font-semibold"><span>{{ __('laundry_orders.figures.total') }} ({{ __('laundry_orders.n_pieces', ['n' => Display::number($look['pieces'])]) }})</span><span>{{ Money::show($look['total']) }}</span></p>
        <p>{{ __('laundry_orders.figures.day') }}: {{ LaundryWords::day($look['due_on']) }}@if ($look['due_time']), {{ LaundryWords::time($look['due_time']) }}@endif</p>
        @if ($vat)<p>{{ __('laundry_orders.figures.vat_later') }}</p>@endif
        <p class="text-gray-700">{{ __('laundry_orders.figures.nothing') }}</p>
    </div>
</section>
