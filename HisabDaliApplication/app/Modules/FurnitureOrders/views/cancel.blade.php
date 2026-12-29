{{-- M71.01 An order is called off: what is kept and what goes back is typed, nothing is proposed. Needs $order, $money, $accounts, $cash, $key. Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('furniture_orders.cancel.title')">
    <a href="{{ route('panel.furniture_orders.show', $order) }}" class="btn-link !px-0">← {{ Display::digits($order->code()) }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('furniture_orders.cancel.title') }}: {{ $order->customer() }}</h1>
    <form method="POST" action="{{ route('panel.furniture_orders.cancel.save', $order) }}" class="card max-w-2xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error">{{ $message }}</p>@enderror
        <p>{{ __('furniture_orders.cancel.paid', ['sum' => Money::show($money['paid'])]) }}</p>
        @if ($money['paid'] > 0)<p class="text-sm">{{ __('furniture_orders.cancel.help') }}</p><x-form.number name="keep" :label="__('furniture_orders.fields.keep')" />
            <div class="grid grid-cols-2 gap-3"><x-form.number name="back" :label="__('furniture_orders.fields.back')" /><x-form.select name="account_id" :label="__('furniture_orders.fields.account_id')" :options="$accounts" :value="$cash" /></div>@endif
        <x-form.text name="reason" :label="__('furniture_orders.fields.reason')" maxlength="200" required />
        <p class="help">{{ __('furniture_orders.cancel.costs') }}</p>
        <button type="submit" class="btn-danger">{{ __('furniture_orders.cancel.save') }}</button></form>
</x-layouts.panel>
