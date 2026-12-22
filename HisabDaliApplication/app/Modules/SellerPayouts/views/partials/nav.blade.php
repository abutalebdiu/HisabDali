{{-- M18.11 The admin's payout pages in one row. Added by hand (batch 16): @include('seller_payouts::partials.nav', ['here' => 'list']) --}}
@include('online_payments::partials.nav', ['active' => 'payouts'])
<div class="mb-4 flex flex-wrap gap-2 text-sm">
    @foreach (['list' => 'admin.seller_payouts.index', 'accounts' => 'admin.seller_payouts.accounts', 'settings' => 'admin.seller_payouts.settings'] as $key => $name)
        <a href="{{ route($name) }}" @class(['whitespace-nowrap underline-offset-4', 'font-semibold underline' => $here === $key, 'text-indigo-700 hover:underline' => $here !== $key])>{{ __('seller_payout.nav.'.$key) }}</a>
    @endforeach
</div>
