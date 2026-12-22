{{-- M18.11 One payout (admin): its orders, agreeing, sending, calling off. Needs $payout, $other (may this admin send it). Added by hand (batch 16). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\SellerPayouts\Models\SellerPayout; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $a = $payout->account;
@endphp
<x-layouts.admin :title="$payout->number">
    @include('seller_payouts::partials.nav', ['here' => 'list'])
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl"><span class="font-mono">{{ $payout->number }}</span> · {{ $payout->stateLabel() }}</h1>
    <div class="mb-4 grid gap-4 lg:grid-cols-2">
        <section class="card">
            <p class="mb-3 font-semibold">{{ $payout->business?->name }} · {{ $payout->gatewayLabel() }}</p>
            @include('seller_payouts::partials.sums')
            <p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ __('seller_payout.mode.'.$payout->settle_mode) }}</p>
        </section>
        <section class="card text-sm">
            <h2 class="font-semibold">{{ __('seller_payout.fields.account') }}</h2>
            @if ($a)
                <p class="mt-1">{{ $a->kindLabel() }}@if ($a->bank_name) · {{ $a->bank_name }}, {{ $a->branch_name }} ({{ $a->routing_no }})@endif</p>
                <p>{{ $a->holder_name }}</p>
                @allowed('admin.seller_payout.settle')
                @if ($payout->state === SellerPayout::APPROVED)<p class="font-mono text-lg">{{ $a->number }}</p>@else<p class="font-mono">••••{{ $a->last4 }}</p>@endif
                @endallowed
                @if (! $a->isUsable() && $payout->isOpen())<p class="text-amber-800">{{ __('seller_payout.too_new') }}</p>@endif
            @endif
            <dl class="mt-3 space-y-1 text-gray-600">
                @if ($payout->approved_at)<div>{{ __('seller_payout.approved_by', ['who' => $payout->approver?->name, 'time' => $time($payout->approved_at)]) }}</div>@endif
                @if ($payout->sent_at)<div>{{ __('seller_payout.sent_by', ['who' => $payout->sender?->name, 'time' => $time($payout->sent_at)]) }}</div><div>{{ __('online_payment.fields.reference') }}: <span class="font-mono">{{ $payout->reference }}</span></div>@endif
                @if ($payout->note)<div>{{ __('seller_payout.fields.note') }}: {{ $payout->note }}</div>@endif
            </dl>
        </section>
    </div>

    @allowed('admin.seller_payout.settle')
    @if ($payout->isOpen())
        <section class="card mb-4 text-sm">
            @if ($payout->state === SellerPayout::DRAFT)
                <p class="text-gray-600">{{ __('seller_payout.approve_help') }}</p>
                <form method="POST" action="{{ route('admin.seller_payouts.approve', $payout->number) }}" class="mt-2">@csrf<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('seller_payout.approve') }}</button></form>
            @elseif (! $other)
                <p class="text-amber-900">{{ __('seller_payout.errors.same_person') }}</p>
            @else
                <p class="text-gray-600">{{ __('seller_payout.sent_help', ['amount' => Money::show($payout->net_paisa)]) }}</p>
                <form method="POST" action="{{ route('admin.seller_payouts.sent', $payout->number) }}" class="mt-2 grid max-w-xl gap-3 sm:grid-cols-2" novalidate>
                    @csrf
                    <x-form.text name="reference" :label="__('online_payment.fields.reference')" maxlength="100" />
                    <x-form.date name="sent_on" :label="__('online_payment.fields.sent_on')" :value="now('Asia/Dhaka')->toDateString()" required />
                    <div class="sm:col-span-2"><button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('seller_payout.sent') }}</button></div>
                </form>
            @endif
            <div class="mt-3 flex flex-wrap items-start gap-4">
                <a href="{{ route('admin.seller_payouts.file', $payout->number) }}" class="btn-secondary">{{ __('seller_payout.file') }}</a>
                <details><summary class="cursor-pointer py-2 text-red-700">{{ __('seller_payout.cancel') }}</summary>
                    <form method="POST" action="{{ route('admin.seller_payouts.cancel', $payout->number) }}" class="mt-2 w-72 max-w-full space-y-2" novalidate>@csrf<x-form.text name="note" :label="__('seller_payout.fields.note')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('seller_payout.cancel') }}</button></form>
                </details>
            </div>
        </section>
    @endif
    @endallowed
    @include('seller_payouts::partials.orders', ['link' => 'admin'])
</x-layouts.admin>
