{{-- M42.03 The money of a bill, a package or a card: one way of paying, two more when it is parted. Needs $accounts, $cash. Added by hand (batch 26). --}}
<section class="card mb-4">
    <h2 class="mb-2 font-semibold">{{ __('salon_packages.pay.title') }}</h2>
    <div class="grid grid-cols-2 gap-3">
        <x-form.select name="payments[0][account_id]" :label="__('salon_packages.pay.account')" :options="$accounts" :value="$cash" />
        <x-form.number name="payments[0][amount]" :label="__('salon_packages.pay.amount')" />
    </div>
    <p class="help">{{ __('salon_packages.pay.help') }}</p>
    <details class="mt-2 text-sm" @if (filled(old('payments.1.amount'))) open @endif>
        <summary class="cursor-pointer text-emerald-800">{{ __('salon_packages.pay.second') }}</summary>
        @foreach ([1, 2] as $n)
            <div class="mt-2 grid grid-cols-2 gap-3">
                <x-form.select :name="'payments['.$n.'][account_id]'" :label="__('salon_packages.pay.account')" :options="$accounts" />
                <x-form.number :name="'payments['.$n.'][amount]'" :label="__('salon_packages.pay.amount')" />
            </div>
        @endforeach
    </details>
    @error('payments')<p class="error">{{ $message }}</p>@enderror
    @if ($errors->has('override_reason') || filled(old('override_reason')))
        <div class="mt-3"><x-form.text name="override_reason" :label="__('parties.credit.override_reason')" maxlength="200" /></div>
    @endif
</section>
