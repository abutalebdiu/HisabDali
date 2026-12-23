{{-- M43.05 The money of an order (/panel/laundry_bills/create?order=…&advance=1): its bill, an advance, or what is due on the bill. Needs $order, $figures, $mode (bill, advance, due), $credit, $outlets, $outletId, $accounts, $cash, $key. Added by hand (batch 27). --}}
@php
    use App\Modules\Ledger\Support\Money;
    $title = $mode === 'due' ? __('laundry_bills.form.due_title') : __($mode === 'advance' ? 'laundry_bills.form.advance_title' : 'laundry_bills.form.title', ['n' => $order->number()]);
    $toPay = max(0, $figures['due'] - $credit);
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ Route::has('panel.laundry_orders.show') ? route('panel.laundry_orders.show', $order) : route('panel.laundry_bills.index') }}" class="btn-link !px-0">← {{ __('laundry_bills.order', ['n' => $order->number()]) }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-4 text-gray-700">{{ $order->name() }}</p>

    <section class="card mb-4 max-w-2xl">
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($order->lines as $line)<li class="flex justify-between gap-3 py-1.5"><span>{{ $line->label() }} · {{ $line->qtyText() }}</span><span class="tabular-nums">{{ Money::show($line->amount_paisa) }}</span></li>@endforeach
            @if ($order->express_paisa > 0)<li class="flex justify-between gap-3 py-1.5"><span>{{ __('laundry_bills.lines.express') }}</span><span class="tabular-nums">{{ Money::show($order->express_paisa) }}</span></li>@endif
            @if ($order->carry_paisa > 0)<li class="flex justify-between gap-3 py-1.5"><span>{{ __('laundry_bills.lines.carry') }}</span><span class="tabular-nums">{{ Money::show($order->carry_paisa) }}</span></li>@endif
        </ul>
        <dl class="mt-2 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 border-t border-gray-200 pt-2 text-sm">
            @if ($order->discount_paisa > 0 && $mode !== 'due')<dt class="text-gray-600">{{ __('laundry_bills.figures.discount') }}</dt><dd class="text-right tabular-nums">{{ Money::show($order->discount_paisa) }}</dd>@endif
            @if ($figures['letoff'] > 0)<dt class="text-gray-600">{{ __('laundry_bills.figures.letoff') }}</dt><dd class="text-right tabular-nums">{{ Money::show($figures['letoff']) }}</dd>@endif
            @if ($figures['vat'] > 0)<dt class="text-gray-600">{{ __('laundry_bills.figures.vat') }}</dt><dd class="text-right tabular-nums">{{ Money::show($figures['vat']) }}</dd>@endif
            <dt class="font-semibold">{{ __('laundry_bills.figures.total') }}</dt><dd class="text-right font-semibold tabular-nums">{{ Money::show($figures['total']) }}</dd>
            @if ($figures['paid'] > 0)<dt class="text-gray-600">{{ __('laundry_bills.figures.advance') }}</dt><dd class="text-right tabular-nums">{{ Money::show($figures['paid']) }}</dd>@endif
            <dt class="font-semibold">{{ __('laundry_bills.figures.to_pay') }}</dt><dd class="text-right text-base font-semibold tabular-nums">{{ Money::show($mode === 'advance' ? $figures['due'] : $toPay) }}</dd>
        </dl>
        @if ($credit > 0 && $mode === 'bill')<p class="help">{{ __('laundry_bills.form.credit', ['sum' => Money::show($credit)]) }}</p>@endif
    </section>

    @if ($figures['billed'] && $mode !== 'due')<p class="card max-w-2xl text-gray-600">{{ __('laundry_bills.errors.nothing') }}</p>
    @else
    <form method="POST" action="{{ route($mode === 'advance' ? 'panel.laundry_bills.advance' : 'panel.laundry_bills.store', $order) }}" class="max-w-2xl" novalidate>
        @csrf <input type="hidden" name="form_key" value="{{ $key }}">
        @if ($mode === 'advance')<p class="mb-3 text-sm text-gray-700">{{ __('laundry_bills.form.advance_help') }}</p>@endif
        @if ($order->party_id === null)
            <section class="card mb-4"><div class="grid gap-3 sm:grid-cols-2"><x-form.text name="new_name" :label="__('laundry_bills.form.name')" :value="$order->customer_name" maxlength="100" /><x-form.mobile name="new_mobile" :label="__('laundry_bills.form.mobile')" :value="$order->mobile" /></div>
                <p class="help">{{ __('laundry_bills.form.account_help') }}</p>@error('party_id')<p class="error">{{ $message }}</p>@enderror</section>
        @endif
        @if ($mode === 'bill')
            <details class="card mb-4" @if ($errors->hasAny(['bill_discount_value', 'notes']) || filled(old('bill_discount_value')) || filled(old('notes'))) open @endif><summary class="cursor-pointer font-semibold">{{ __('laundry_bills.form.more') }}</summary>
                <div class="mt-3 grid grid-cols-2 gap-3">
                    <x-form.number name="bill_discount_value" :label="__('laundry_bills.form.discount')" :value="$order->discount_paisa > 0 ? rtrim(rtrim((string) $order->discount_value, '0'), '.') : null" />
                    <div><label for="bill_discount_type" class="label">&nbsp;</label><select id="bill_discount_type" name="bill_discount_type" class="input" aria-label="{{ __('laundry_bills.form.discount') }}">@foreach (['amount' => __('laundry_bills.form.amount').' (৳)', 'percent' => __('laundry_bills.form.percent')] as $k => $label)<option value="{{ $k }}" @selected(old('bill_discount_type', $order->discount_type) === $k)>{{ $label }}</option>@endforeach</select></div>
                    <div class="col-span-2"><x-form.text name="notes" :label="__('laundry_bills.form.notes')" maxlength="200" /></div>
                </div>
            </details>
            @if (count($outlets) > 1)<section class="card mb-4"><x-form.select name="outlet_id" :label="__('laundry_bills.form.outlet')" :options="$outlets" :value="$outletId" /></section>
            @elseif ($outletId)<input type="hidden" name="outlet_id" value="{{ $outletId }}">@endif
        @endif
        @include('laundry_bills::partials.pay', ['help' => __('laundry_bills.form.'.['bill' => 'pay_help', 'advance' => 'advance_pay_help', 'due' => 'due_pay_help'][$mode])])
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('laundry_bills.form.'.['bill' => 'save', 'advance' => 'save_advance', 'due' => 'save_due'][$mode]) }}</button>
        @if ($mode === 'advance')<a href="{{ route('panel.laundry_bills.create', ['order' => $order]) }}" class="btn-link">{{ __('laundry_bills.waiting.make') }}</a>@elseif ($mode === 'bill' && $figures['due'] > 0)<a href="{{ route('panel.laundry_bills.create', ['order' => $order, 'advance' => 1]) }}" class="btn-link">{{ __('laundry_bills.form.save_advance') }}</a>@endif
    </form>
    @endif
</x-layouts.panel>
