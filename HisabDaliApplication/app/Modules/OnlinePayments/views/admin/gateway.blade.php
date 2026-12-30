{{-- M18.03 One gateway's keys, agreement, limits and switch (admin). Needs $gateway, $fields, $missing. A saved key is never shown. Added by hand (batch 15). --}}
@php
    use App\Modules\OnlinePayments\Support\Gateways; use App\Modules\Stock\Support\Num;
    $on = fn (string $key) => old('change_reason') === null ? (bool) $gateway->{$key} : (bool) old($key);
@endphp
<x-layouts.admin :title="$gateway->label()">
    @include('online_payments::partials.nav', ['active' => 'gateways'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $gateway->label() }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('online_payment.gateways.about.'.$gateway->key) }}</p>
    <form method="POST" action="{{ route('admin.payment_gateways.update', $gateway->key) }}" class="space-y-6" novalidate autocomplete="off">
        @csrf
        @method('PUT')
        @if ($fields !== [])
            <section class="card">
                <h2 class="font-semibold">{{ __('online_payment.gateways.keys_title') }}</h2>
                <p class="help">{{ __('online_payment.gateways.keys_help') }}</p>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    @foreach ($fields as $field => $long)
                        <div @class(['sm:col-span-2' => $long])>
                            <label for="key_{{ $field }}" class="label">{{ __('online_payment.gateways.keys.'.$field) }}@if ($gateway->secret($field) !== '') <span class="font-normal text-emerald-800">({{ __('online_payment.gateways.key_there') }})</span>@endif</label>
                            @if ($long)<textarea id="key_{{ $field }}" name="keys[{{ $field }}]" rows="4" maxlength="6000" class="input font-mono text-xs" autocomplete="off" spellcheck="false"></textarea>
                            @else<input id="key_{{ $field }}" type="password" name="keys[{{ $field }}]" maxlength="200" class="input font-mono" autocomplete="new-password">@endif
                            @error('keys.'.$field)<p class="error">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <x-form.checkbox name="sandbox" :label="__('online_payment.gateways.fields.sandbox')" :checked="$on('sandbox')" :help="__('online_payment.gateways.help.sandbox')" />
            </section>
            <section class="card">
                <h2 class="font-semibold">{{ __('online_payment.gateways.agreement_title') }}</h2>
                <p class="help">{{ __('online_payment.gateways.agreement_help') }}</p>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <x-form.text name="agreement_no" :label="__('online_payment.gateways.fields.agreement_no')" :value="$gateway->agreement_no" maxlength="100" />
                    <x-form.date name="agreement_on" :label="__('online_payment.gateways.fields.agreement_on')" :value="$gateway->agreement_on?->toDateString()" />
                </div>
                <x-form.checkbox name="holds_money" :label="__('online_payment.gateways.fields.holds_money')" :checked="$on('holds_money')" :help="__('online_payment.gateways.help.holds_money')" />
            </section>
        @endif
        <section class="card">
            <h2 class="font-semibold">{{ __('online_payment.gateways.settle_title') }}</h2>
            <p class="help">{{ __('online_payment.gateways.settle_help') }}</p>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2"><x-form.select name="settle_mode" :label="__('online_payment.gateways.fields.settle_mode')" :value="$gateway->settle_mode" :options="__('online_payment.gateways.modes')" required /></div>
                <x-form.text name="legal_no" :label="__('online_payment.gateways.fields.legal_no')" :value="$gateway->legal_no" :help="__('online_payment.gateways.help.legal_no')" maxlength="100" />
                <x-form.date name="legal_on" :label="__('online_payment.gateways.fields.legal_on')" :value="$gateway->legal_on?->toDateString()" />
            </div>
        </section>
        @if (Gateways::paysBack($gateway->key))
            <section class="card">
                <h2 class="font-semibold">{{ __('online_payment.gateways.refunds_title') }}</h2>
                <x-form.checkbox name="refunds_by_api" :label="__('online_payment.gateways.fields.refunds_by_api')" :checked="$on('refunds_by_api')" :help="__('online_payment.gateways.help.refunds_by_api')" />
                <x-form.checkbox name="refunds_auto" :label="__('online_payment.gateways.fields.refunds_auto')" :checked="$on('refunds_auto')" :help="__('online_payment.gateways.help.refunds_auto')" />
            </section>
        @else
            <section class="card">
                <h2 class="font-semibold">{{ __('online_payment.gateways.refunds_title') }}</h2>
                <p class="mt-1 text-sm text-gray-700">{{ __('online_payment.gateways.refunds_by_hand', ['way' => $gateway->label()]) }}</p>
            </section>
        @endif
        <section class="card">
            <h2 class="font-semibold">{{ __('online_payment.gateways.limits_title') }}</h2>
            <div class="mt-3 grid gap-4 sm:grid-cols-3">
                <x-form.number name="min_taka" :label="__('online_payment.gateways.fields.min_taka')" :value="intdiv($gateway->min_paisa, 100)" :decimals="0" required />
                <x-form.number name="max_taka" :label="__('online_payment.gateways.fields.max_taka')" :value="intdiv($gateway->max_paisa, 100)" :decimals="0" :help="__('online_payment.gateways.help.max_taka')" required />
                <x-form.number name="fee_percent" :label="__('online_payment.gateways.fields.fee_percent')" :value="Num::format($gateway->fee_bp, 2)" :decimals="2" :help="__('online_payment.gateways.help.fee_percent')" required />
            </div>
            <x-form.checkbox name="seller_pays_fee" :label="__('online_payment.gateways.fields.seller_pays_fee')" :checked="$on('seller_pays_fee')" :help="__('online_payment.gateways.help.seller_pays_fee')" />
        </section>
        <section class="card">
            <x-form.checkbox name="fees_enabled" :label="__('online_payment.gateways.fields.fees_enabled')" :checked="$on('fees_enabled')" :help="__('online_payment.gateways.help.fees_enabled')" />
            <x-form.checkbox name="enabled" :label="__('online_payment.gateways.fields.enabled')" :checked="$on('enabled')" :help="__('online_payment.gateways.help.enabled')" />
            <div class="mt-4"><x-form.textarea name="change_reason" :label="__('online_payment.gateways.fields.change_reason')" maxlength="200" rows="2" required /></div>
        </section>
        <button type="submit" class="btn-primary h-11 !bg-indigo-600 px-6 hover:!bg-indigo-700">{{ __('ui.save') }}</button>
    </form>
</x-layouts.admin>
