{{-- M71.01 Money for an order: an advance, or what is left. Needs $order, $accounts, $cash, $key. Says no sum. Added by hand (batch 42). --}}
<form method="POST" action="{{ route('panel.furniture_orders.pay', $order) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
    <h2 class="font-semibold">{{ __('furniture_orders.money.pay') }}</h2>@unless ($order->isBilled())<p class="help">{{ __('furniture_orders.money.pay_help') }}</p>@endunless
    <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('furniture_orders.fields.paid')" /><x-form.select name="account_id" :label="__('furniture_orders.fields.account_id')" :options="$accounts" :value="$cash" /></div>
    <button type="submit" class="btn-primary mt-3">{{ __('furniture_orders.money.pay_save') }}</button></form>
