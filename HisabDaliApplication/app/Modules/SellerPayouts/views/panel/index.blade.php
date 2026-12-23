{{-- M18.11 The seller's payouts and account (/panel/seller/payouts). Needs $account, $waiting, $refused (the newest sent), $payouts, $parts (DuesParts). Added by hand (batch 16). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\SellerPayouts\Models\SellerPayout; use App\Modules\SellerPayouts\Models\SellerPayoutAccount; use App\Support\Display;
    $kinds = collect(SellerPayoutAccount::KINDS)->mapWithKeys(fn ($k) => [$k => __('seller_payout.kinds.'.$k)])->all();
@endphp
<x-layouts.panel :title="__('seller_payout.panel.title')">
    <h1 class="text-xl font-semibold">{{ __('seller_payout.panel.title') }}</h1>
    <p class="mb-4 mt-1 max-w-2xl text-sm text-gray-600">{{ $parts['shop'] ? __('seller_payout.panel.intro') : __('service_online.panel.payouts_intro') }} <a href="{{ route('panel.online_money.index') }}" class="underline">{{ __('online_payment.seller.title') }}</a></p>

    <section class="card mb-4 text-sm">
        <h2 class="font-semibold">{{ __('seller_payout.fields.account') }}</h2>
        @if ($account)
            <p class="mt-1">{{ $account->short() }} · {{ $account->holder_name }}</p>
            @if (! $account->isUsable())<p class="text-amber-800">{{ __('seller_payout.panel.from', ['time' => Display::digits($account->usable_from->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'))]) }}</p>@endif
        @elseif (! $waiting)
            <p class="mt-1 text-amber-800">{{ __('seller_payout.panel.no_account') }}</p>
        @endif
        @if ($waiting)<p class="mt-1 text-gray-700">{{ __('seller_payout.panel.waiting', ['account' => $waiting->short()]) }}</p>@endif
        @if ($refused?->state === SellerPayoutAccount::REFUSED)<p class="mt-1 text-red-700">{{ __('seller_payout.panel.refused', ['account' => $refused->short(), 'reason' => $refused->note]) }}</p>@endif
        @allowed('commerce.seller.payout.update')
        <details class="mt-3" @if ($errors->any() || (! $account && ! $waiting)) open @endif>
            <summary class="cursor-pointer text-emerald-700">{{ __('seller_payout.panel.'.($account || $waiting ? 'change' : 'add')) }}</summary>
            <form method="POST" action="{{ route('panel.seller_payouts.account') }}" class="mt-3 grid max-w-2xl gap-3 sm:grid-cols-2" novalidate autocomplete="off">
                @csrf
                <x-form.select name="kind" :label="__('seller_payout.fields.kind')" :options="$kinds" required />
                <x-form.text name="holder_name" :label="__('seller_payout.fields.holder_name')" :help="__('seller_payout.panel.holder_help')" maxlength="120" required />
                <x-form.text name="number" :label="__('seller_payout.fields.number_of')" inputmode="numeric" maxlength="30" required />
                <x-form.text name="bank_name" :label="__('seller_payout.fields.bank_name')" :help="__('seller_payout.panel.bank_only')" maxlength="120" />
                <x-form.text name="branch_name" :label="__('seller_payout.fields.branch_name')" maxlength="120" />
                <x-form.text name="routing_no" :label="__('seller_payout.fields.routing_no')" inputmode="numeric" maxlength="12" />
                <div>
                    <label for="password" class="label">{{ __('seller_payout.fields.password') }}</label>
                    <input id="password" type="password" name="password" class="input" autocomplete="current-password" required>
                    @error('password')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
            </form>
        </details>
        @endallowed
    </section>

    @if ($payouts->isEmpty())
        <p class="card text-gray-600">{{ __('seller_payout.panel.empty') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($payouts as $payout)
                <li class="card text-sm">
                    <div class="flex flex-wrap justify-between gap-2">
                        <span><a href="{{ route('panel.seller_payouts.show', $payout->number) }}" class="btn-link !px-0 font-mono">{{ $payout->number }}</a> · {{ __($parts['service'] ? 'service_online.panel.count' : 'cod.orders', ['count' => Display::number($payout->orders)]) }} · {{ __('seller_payout.panel.states.'.$payout->state) }}</span>
                        <span class="font-semibold">{{ Money::show($payout->net_paisa) }}</span>
                    </div>
                    @if ($payout->state === SellerPayout::SENT)<p class="mt-1 text-gray-600">{{ Display::digits($payout->sent_on->format('d-m-Y')) }} · {{ $payout->account?->short() }} · <span class="font-mono">{{ $payout->reference }}</span></p>@endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $payouts->links() }}</div>
    @endif
</x-layouts.panel>
