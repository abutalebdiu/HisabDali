{{-- M82.05 One bill (/panel/rest_bills/{bill}): what was in it, the sums, how it was paid, taking it back. Needs $bill, $memo, $returns, $owed, $others, $block. Added by hand (batch 46). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\RestBills\Support\BillList; use App\Modules\RestSettings\Support\RestSettings; use App\Support\Display; $sale = $bill->voucher; @endphp
<x-layouts.panel :title="__('rest_bills.one', ['number' => Display::digits($bill->number())])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.rest_bills.index', ['day' => $bill->day->toDateString()]) }}" class="btn-link !px-0">← {{ __('rest_bills.title') }}</a></p>
    <div class="mb-1 flex flex-wrap items-center gap-2">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $bill->place() }} · {{ __('rest_bills.one', ['number' => Display::digits($bill->number())]) }}</h1>
        @unless ($bill->stands)<span class="rounded-full bg-gray-200 px-2 py-0.5 text-sm">{{ __('rest_bills.undone') }}</span>@endunless
    </div>
    <p class="mb-4 text-sm text-gray-600">{{ Display::date($bill->day) }}@if ($bill->waiter) · {{ __('rest_bills.waiter') }}: {{ $bill->waiter->name }}@endif @if ($sale->party) · {{ $sale->party->name }}@endif</p>

    <div class="mb-4 flex flex-wrap gap-2">
        <a href="{{ route('panel.rest_bills.receipt', $bill) }}" target="_blank" rel="noopener" class="btn-primary">{{ __('rest_bills.receipt') }}</a>
        @if ($bill->order_id)
            @if ($bill->order?->isOpen())<a href="{{ route('panel.rest_bills.create', $bill->order_id) }}" class="btn-secondary">{{ __($bill->stands ? 'rest_bills.next_part' : 'rest_bills.again') }}</a>@endif
            @allowed('service.restaurant.order.view')<a href="{{ route('panel.rest_orders.show', $bill->order_id) }}" class="btn-secondary">{{ __('rest_bills.open_order') }}</a>@endallowed
        @endif
        @allowed('core.sales.sale.view')<a href="{{ route('panel.sales.show', $sale) }}" class="btn-secondary">{{ __('rest_bills.open_sale') }}</a>@endallowed
        @if ($bill->stands && $owed > 0 && $sale->party_id)@allowed('core.sales.collection.create')<a href="{{ route('panel.collections.create', ['party' => $sale->party_id]) }}" class="btn-secondary">{{ __('rest_bills.collect') }}</a>@endallowed @endif
    </div>

    <div class="grid max-w-4xl gap-4 lg:grid-cols-2">
        <section class="card"><h2 class="mb-2 font-semibold">{{ __('rest_bills.food') }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($memo['items'] as $row)<li class="flex justify-between gap-3 py-2"><span>{{ $row['name'] }}<span class="block text-sm text-gray-600">{{ Display::quantity($row['qty']) }} × {{ Money::show($row['rate']) }}</span></span><span>{{ Money::show($row['amount']) }}</span></li>@endforeach</ul>
        </section>
        <section class="card">
            @include('rest_bills::partials.sums', ['sum' => ['food' => $bill->food_paisa, 'less' => $bill->less_paisa, 'service' => $bill->service_paisa, 'service_text' => $bill->service_kind === 'percent' ? RestSettings::serviceText('percent', $bill->service_figure) : null, 'vat' => $bill->vat_paisa, 'inside' => $bill->vat_inside, 'total' => (int) $sale->total_paisa]])
            <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 border-t border-gray-100 pt-2 text-sm">
                @foreach (BillList::payments($bill) as $name => $paisa)<dt>{{ $name }}</dt><dd class="text-right">{{ Money::show($paisa) }}</dd>@endforeach
                @if ($owed > 0)<dt class="text-amber-800">{{ __('rest_bills.owed_now') }}</dt><dd class="text-right text-amber-800">{{ Money::show($owed) }}</dd>@endif
            </dl>
            @if ($others->isNotEmpty())<p class="mt-2 text-sm text-gray-700">{{ __('rest_bills.other_parts') }}: @foreach ($others as $one)<a href="{{ route('panel.rest_bills.show', $one) }}" class="underline">{{ __('rest_bills.part', ['n' => Display::number($one->part)]) }} ({{ Money::show((int) $one->voucher->total_paisa) }})</a>@if (! $loop->last), @endif @endforeach</p>@endif
            @if ($returns->isNotEmpty())<p class="mt-2 text-sm text-amber-800">{{ __('rest_bills.back', ['sum' => Money::show((int) $returns->sum('total_paisa'))]) }}. {{ __('rest_bills.back_help') }}</p>@endif
        </section>
    </div>

    @if ($bill->stands)
        @allowed('service.restaurant.bill.manage')
        <section class="card mt-4 max-w-4xl"><h2 class="font-semibold">{{ __('rest_bills.undo.title') }}</h2>
            @if ($block)<p class="mt-1 text-sm text-gray-600">{{ $block }}</p>
            @elseif ($returns->isNotEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('rest_bills.undo.has_return') }}</p>
            @else
                <p class="help">{{ __('rest_bills.undo.help') }}</p>
                <form method="POST" action="{{ route('panel.rest_bills.undo', $bill) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf
                    <div class="min-w-0 flex-1"><x-form.text name="reason" :label="__('rest_bills.undo.reason')" maxlength="250" required /></div>
                    <button type="submit" class="btn-danger">{{ __('rest_bills.undo.press') }}</button>
                </form>
            @endif
        </section>
        @endallowed
    @endif
</x-layouts.panel>
