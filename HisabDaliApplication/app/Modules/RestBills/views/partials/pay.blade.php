{{-- M82.05 How the money comes: one way for all of it, more when it is parted (cash, card, bKash, Nagad). Needs $accounts, $cash. Added by hand (batch 46). --}}
<section class="card">
    <h2 class="mb-2 font-semibold">{{ __('rest_bills.pay.title') }}</h2>
    <div class="grid grid-cols-2 gap-3">
        <x-form.select name="payments[0][account_id]" :label="__('rest_bills.pay.account')" :options="$accounts" :value="$cash" />
        <x-form.number name="payments[0][amount]" :label="__('rest_bills.pay.amount')" class="text-lg" />
    </div>
    <p class="help">{{ __('rest_bills.pay.help') }}</p>
    <details class="mt-2" @if (filled(old('payments.1.amount')) || $errors->hasAny(['payments.1.amount', 'payments.2.amount', 'payments.3.amount'])) open @endif>
        <summary class="cursor-pointer text-emerald-800">{{ __('rest_bills.pay.more') }}</summary>
        @foreach ([1, 2, 3] as $n)
            <div class="mt-2 grid grid-cols-2 gap-3">
                <x-form.select :name="'payments['.$n.'][account_id]'" :label="__('rest_bills.pay.account')" :options="$accounts" />
                <x-form.number :name="'payments['.$n.'][amount]'" :label="__('rest_bills.pay.amount')" />
            </div>
        @endforeach
    </details>
    @error('payments')<p class="error">{{ $message }}</p>@enderror
    @allowed('core.ledger.payment_account.create')<p class="help">{{ __('rest_bills.pay.card') }} <a href="{{ route('panel.money_accounts.create') }}" class="underline">{{ __('rest_bills.pay.add_account') }}</a></p>@endallowed
</section>
