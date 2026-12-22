{{-- M18.11 Accounts sellers want their money in (admin). Needs $accounts, $state, $waiting. Added by hand (batch 16). --}}
@php use App\Modules\SellerPayouts\Models\SellerPayoutAccount; use App\Support\Display; @endphp
<x-layouts.admin :title="__('seller_payout.nav.accounts')">
    @include('seller_payouts::partials.nav', ['here' => 'accounts'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('seller_payout.nav.accounts') }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('seller_payout.accounts_intro') }}</p>
    <div class="mb-4 flex flex-wrap gap-2 text-sm">
        @foreach (['waiting', 'approved', 'refused', 'replaced'] as $key)
            <a href="{{ route('admin.seller_payouts.accounts', ['show' => $key]) }}" @class(['whitespace-nowrap rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $state === $key, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $state !== $key])>{{ __('seller_payout.account_states.'.$key) }}@if ($key === 'waiting') {{ Display::number($waiting) }}@endif</a>
        @endforeach
    </div>
    @forelse ($accounts as $account)
        <section class="card mb-3 text-sm">
            <p class="font-semibold">{{ $account->business?->name }} <span class="font-normal text-gray-500">({{ $account->business?->owner?->name }})</span></p>
            <p class="mt-1">{{ $account->kindLabel() }}@if ($account->bank_name) · {{ $account->bank_name }}, {{ $account->branch_name }} ({{ $account->routing_no }})@endif</p>
            <p>{{ __('seller_payout.fields.holder_name') }}: <b>{{ $account->holder_name }}</b></p>
            <p class="font-mono">@allowed('admin.seller_payout.settle'){{ $account->state === SellerPayoutAccount::WAITING ? $account->number : '••••'.$account->last4 }}@else••••{{ $account->last4 }}@endallowed</p>
            @if ($account->note)<p class="text-gray-600">{{ $account->note }}</p>@endif
            @if ($account->state === SellerPayoutAccount::WAITING)
                @allowed('admin.seller_payout.settle')
                <div class="mt-3 flex flex-wrap items-start gap-4">
                    <form method="POST" action="{{ route('admin.seller_payouts.accounts.accept', $account->id) }}">@csrf<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('seller_payout.accept') }}</button></form>
                    <details><summary class="cursor-pointer py-2 text-red-700">{{ __('seller_payout.refuse') }}</summary>
                        <form method="POST" action="{{ route('admin.seller_payouts.accounts.refuse', $account->id) }}" class="mt-2 w-72 max-w-full space-y-2" novalidate>@csrf<x-form.text name="note" :id="'note_'.$loop->index" :label="__('seller_payout.fields.note')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('seller_payout.refuse') }}</button></form>
                    </details>
                </div>
                @endallowed
            @endif
        </section>
    @empty
        <p class="card text-gray-600">{{ __('seller_payout.no_accounts') }}</p>
    @endforelse
    <div class="mt-4">{{ $accounts->links() }}</div>
</x-layouts.admin>
