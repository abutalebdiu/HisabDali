{{-- M80.18 Where the seller wants the money of safe deals. Needs $account. Added by hand (batch 48). --}}
@php use App\Modules\SafeDeals\Models\SafeDealAccount; use App\Support\Display; $kinds = collect(SafeDealAccount::KINDS)->mapWithKeys(fn ($k) => [$k => __('seller_payout.kinds.'.$k)])->all(); @endphp
<x-layouts.market :title="__('safe_deals.account.title')" active="ads" :sample="false">
    <div class="mx-auto max-w-2xl space-y-4">
        <a href="{{ route('account.safe_deals.index') }}" class="text-sm font-medium text-violet-700 hover:underline">← {{ __('safe_deals.title') }}</a>
        <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-5 text-sm shadow-sm">
            <h1 class="text-xl font-bold text-gray-900">{{ __('safe_deals.account.title') }}</h1>
            <p class="text-gray-600">{{ __('safe_deals.account.intro', ['hours' => Display::number((int) App\Modules\SafeDeals\Support\SafeDealSettings::get('account_hours'))]) }}</p>
            @if ($account)
                <p class="font-medium">{{ Display::digits($account->short()) }} · {{ $account->holder_name }}</p>
                @if (! $account->isUsable())<p class="text-amber-800">{{ __('safe_deals.account.from', ['time' => Display::digits($account->usable_from->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'))]) }}</p>@endif
            @endif
            <details @if ($errors->any() || ! $account) open @endif>
                <summary class="cursor-pointer font-medium text-violet-700">{{ __('safe_deals.account.'.($account ? 'change' : 'add')) }}</summary>
                <form method="POST" action="{{ route('account.safe_deals.account.save') }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate autocomplete="off">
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
                    <div class="sm:col-span-2"><button type="submit" class="btn-primary h-11">{{ __('ui.save') }}</button></div>
                </form>
            </details>
        </section>
    </div>
</x-layouts.market>
