{{-- M71.01 The bill, with the delivery or before it. Needs $order, $money, $accounts, $cash, $key. Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $row = 'flex justify-between gap-3'; @endphp
<x-layouts.panel :title="__('furniture_orders.bill.title')">
    <a href="{{ route('panel.furniture_orders.show', $order) }}" class="btn-link !px-0">← {{ Display::digits($order->code()) }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('furniture_orders.bill.title') }}: {{ $order->customer() }}</h1>
    <section class="card mb-4 max-w-2xl"><p class="text-sm">{{ __('furniture_orders.bill.help') }} @if (Access::allows('commerce.furniture.order.manage'))<a href="{{ route('panel.furniture_orders.edit', $order) }}" class="btn-link !px-0">{{ __('furniture_orders.bill.change') }}</a>@endif</p>
        <ul class="mt-2 divide-y divide-gray-100">@foreach ($order->pieces as $p)<li class="{{ $row }} py-2"><span>{{ $p->what }}@if ($p->qty > 1) · {{ Display::number($p->qty) }} × {{ Money::show((int) $p->price_paisa) }}@endif</span><span class="shrink-0">{{ Money::show($p->paisa) }}</span></li>@endforeach
            @if ($order->discount_paisa > 0)<li class="{{ $row }} py-2"><span>{{ __('furniture_orders.show.discount') }}</span><span>- {{ Money::show($order->discount_paisa) }}</span></li>@endif</ul>
        <p class="{{ $row }} border-t border-gray-200 pt-2 font-semibold"><span>{{ __('furniture_orders.money.total') }}</span><span>{{ Money::show($money['total']) }}</span></p>@if ($money['vat'] > 0)<p class="{{ $row }} text-sm text-gray-600"><span>{{ __('furniture_orders.show.vat') }}</span><span>{{ Money::show($money['vat']) }}</span></p>@endif
        <p class="{{ $row }}"><span>{{ __('furniture_orders.money.paid') }}</span><span>{{ Money::show($money['paid']) }}</span></p><p class="{{ $row }} text-lg font-semibold"><span>{{ __('furniture_orders.money.due') }}</span><span>{{ Money::show($money['due']) }}</span></p></section>
    <form method="POST" action="{{ route('panel.furniture_orders.bill.save', $order) }}" class="card max-w-2xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error">{{ $message }}</p>@enderror
        @if ($money['total'] <= 0)<p>{{ __('furniture_orders.bill.free') }}</p>@endif
        <div class="max-w-xs"><x-form.date name="billed_on" :label="__('furniture_orders.fields.billed_on')" :value="$order::today()" /></div>
        <x-form.checkbox name="delivered" :label="__('furniture_orders.fields.delivered')" :checked="true" /><p class="help">{{ __('furniture_orders.bill.delivered_help') }}</p>
        @if ($money['due'] > 0 && Access::allows('commerce.furniture.money.take'))<div class="grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('furniture_orders.fields.paid')" /><x-form.select name="account_id" :label="__('furniture_orders.fields.account_id')" :options="$accounts" :value="$cash" /></div><p class="help">{{ __('furniture_orders.bill.due_help') }}</p>@endif
        @error('override_reason')<x-form.text name="override_reason" :label="__('furniture_orders.fields.override_reason')" maxlength="200" />@enderror
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('furniture_orders.bill.save') }}</button></form>
</x-layouts.panel>
