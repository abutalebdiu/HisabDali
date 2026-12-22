{{-- M18.11 One payout, for the seller. Needs $payout. Added by hand (batch 16). --}}
<x-layouts.panel :title="$payout->number">
    <h1 class="mb-4 text-xl font-semibold"><span class="font-mono">{{ $payout->number }}</span> · {{ __('seller_payout.panel.states.'.$payout->state) }}</h1>
    <section class="card mb-4 max-w-xl">
        @include('seller_payouts::partials.sums')
        @if ($payout->reference)<p class="mt-3 text-sm text-gray-600">{{ $payout->account?->short() }} · {{ __('online_payment.fields.reference') }}: <span class="font-mono">{{ $payout->reference }}</span></p>@endif
    </section>
    @include('seller_payouts::partials.orders', ['link' => 'panel'])
</x-layouts.panel>
