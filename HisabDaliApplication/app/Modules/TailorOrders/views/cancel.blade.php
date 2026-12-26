{{-- M62.03 An order is called off: the cloth, what was done, the money. Needs $order, $money, $cut, $cloth, $accounts, $cash, $key. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('tailor_orders.cancel.title')">
    <a href="{{ route('panel.tailor_orders.show', $order) }}" class="btn-link !px-0">← {{ __('tailor_orders.one', ['n' => $order->number()]) }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('tailor_orders.cancel.title') }}: {{ $order->number() }} · {{ $order->name() }}</h1>
    <form method="POST" action="{{ route('panel.tailor_orders.cancel.save', $order) }}" class="card max-w-2xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        <p>{{ __($cut ? 'tailor_orders.cancel.cut' : 'tailor_orders.cancel.uncut') }} {{ __('tailor_orders.cancel.paid', ['sum' => Money::show($money['paid'])]) }}</p>
        <x-form.text name="reason" :label="__('tailor_orders.fields.reason')" maxlength="200" required />
        @if ($cloth)@if ($cut)<p class="text-sm text-gray-700">{{ __('tailor_orders.cancel.cloth_cut') }}</p>@else<x-form.checkbox name="cloth_back" :label="__('tailor_orders.cancel.cloth_back', ['sum' => Money::show($money['cloth'])])" :checked="true" />@endif @endif
        <x-form.number name="charge" :label="__('tailor_orders.fields.charge')" :help="__('tailor_orders.cancel.charge_help')" />
        @if ($money['paid'] > 0)
            <div class="grid grid-cols-2 gap-3"><x-form.number name="back" :label="__('tailor_orders.fields.back')" :help="__('tailor_orders.cancel.back_help')" /><x-form.select name="account_id" :label="__('tailor_orders.fields.account_id')" :options="$accounts" :value="$cash" /></div>
            <x-form.checkbox name="keep" :label="__('tailor_orders.cancel.keep')" :help="__('tailor_orders.cancel.keep_help')" />
        @endif
        @error('override_reason')<x-form.text name="override_reason" :label="__('tailor_orders.fields.override_reason')" maxlength="200" />@enderror
        <button type="submit" class="btn-danger">{{ __('tailor_orders.cancel.save') }}</button>
    </form>
</x-layouts.panel>
