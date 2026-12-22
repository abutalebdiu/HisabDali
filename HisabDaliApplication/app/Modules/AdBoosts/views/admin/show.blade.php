{{-- M80.11 One paid order of an ad for the admin: the payment to compare, when it runs, money to give back. Needs $order, $pending, $unused. Added by hand (batch 20). --}}
@php
    use App\Modules\AdBoosts\Models\AdOrder; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use App\Support\Site\Locations; use App\Support\Site\SampleCatalog;
    $may = Access::allows('admin.ad_order.update');
    $district = Locations::district($order->price_district);
@endphp
<x-layouts.admin :title="$order->number">
    @include('classifieds::partials.admin_nav', ['active' => 'orders'])
    <a href="{{ route('admin.ad_orders.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('ad_boosts.admin.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold"><span class="font-mono">{{ $order->number }}</span> @include('ad_boosts::partials.stage')</h1>
    @error('state')<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4">
            <section class="card">
                <dl class="grid grid-cols-[7rem_1fr] gap-x-4 gap-y-2 text-sm">
                    <dt class="text-gray-500">{{ __('ad_boosts.admin.person') }}</dt><dd>{{ $order->user?->name }}</dd>
                    <dt class="text-gray-500">{{ __('ad_boosts.order.ad') }}</dt>
                    <dd class="break-words">{{ $order->ad_title ?: '—' }}
                        @if ($order->ad_id && $order->ad?->number && ! $order->ad->isDraft() && Access::allows('admin.ad.view'))<a href="{{ route('admin.ads.show', $order->ad_id) }}" class="block font-mono text-indigo-700 hover:underline">{{ $order->ad->number }}</a>
                        @elseif ($order->ad_number)<span class="block font-mono text-gray-600">{{ $order->ad_number }}</span>@endif
                        @if ($order->ad)<span class="block text-xs text-gray-500">{{ __('classifieds.states.'.$order->ad->state) }}</span>@endif</dd>
                    <dt class="text-gray-500">{{ __('ad_boosts.admin.what') }}</dt><dd>{{ $order->what() }}</dd>
                    <dt class="text-gray-500">{{ __('ad_boosts.order.total') }}</dt><dd class="font-semibold">{{ $order->totalText() }}</dd>
                    <dt class="text-gray-500">{{ __('ad_boosts.admin.price_of') }}</dt><dd>{{ $order->priceCategory?->path() ?? __('ad_boosts.every_category') }}, {{ $district ? SampleCatalog::t($district) : __('ad_boosts.every_district') }}</dd>
                    <dt class="text-gray-500">{{ __('ad_boosts.admin.ordered') }}</dt><dd>{{ AdOrder::day($order->created_at) }}</dd>
                    @if ($order->paid_at)<dt class="text-gray-500">{{ __('ad_boosts.admin.paid') }}</dt><dd>{{ AdOrder::day($order->paid_at) }}</dd>@endif
                    @if ($order->starts_at)<dt class="text-gray-500">{{ __('ad_boosts.order.runs') }}</dt><dd>{{ AdOrder::day($order->starts_at) }}@if ($order->feature !== 'bump') → {{ AdOrder::day($order->ends_at) }}@endif</dd>@endif
                    @if ($unused > 0)<dt class="text-gray-500">{{ __('ad_boosts.admin.unused') }}</dt><dd>{{ Money::show($unused) }}</dd>@endif
                    @if ($order->cancelled_at)<dt class="text-gray-500">{{ __('ad_boosts.stages.cancelled') }}</dt><dd>{{ AdOrder::day($order->cancelled_at) }}<span class="block text-xs text-gray-500">{{ __('ad_boosts.cancel_why.'.$order->cancel_reason) }}</span></dd>@endif
                </dl>
            </section>
            @foreach ($order->payments as $payment)
                <section class="card">
                    <h2 class="mb-2 text-sm font-semibold">{{ __('ad_boosts.payment_states.'.$payment->status) }}</h2>
                    <dl class="grid grid-cols-[7rem_1fr] gap-x-4 gap-y-2 text-sm">
                        <dt class="text-gray-500">{{ __('invoice_payments.fields.method') }}</dt><dd>{{ $payment->methodText() }}</dd>
                        @include('platform_pay::partials.admin_line', ['row' => $payment])
                        <dt class="text-gray-500">{{ __('invoice_payments.fields.sender_account') }}</dt><dd class="font-mono">{{ $may && $payment->sender_account ? Display::digits((string) $payment->sender_account) : $payment->maskedAccount() }}</dd>
                        <dt class="text-gray-500">{{ __('invoice_payments.fields.txn_id') }}</dt><dd class="font-mono font-medium">{{ $payment->txn_id }}</dd>
                        @if ($payment->txn_id_claimed)<dt class="text-gray-500">{{ __('sms_payments.txn_id_claimed') }}</dt><dd class="font-mono text-gray-600">{{ $payment->txn_id_claimed }}</dd>@endif
                        <dt class="text-gray-500">{{ __('invoice_payments.fields.paid_on') }}</dt><dd>{{ Display::date($payment->paid_on) }}</dd>
                        @if ($payment->decided_at)
                            <dt class="text-gray-500">{{ __('sms_payments.decided') }}</dt>
                            <dd>@if ($payment->received_paisa)<span class="block">{{ __('sms_payments.amount_received') }}: {{ Money::show($payment->received_paisa) }}</span>@endif
                                @if ($payment->note)<span class="block">{{ $payment->note }}</span>@endif
                                @if ($payment->reject_reason)<span class="block text-rose-700">{{ $payment->reject_reason }}</span>@endif
                                <span class="block text-xs text-gray-500">{{ __('sms_payments.decided_by', ['name' => $payment->decider?->name ?? ($payment->isOnline() ? __('platform_pay.by_company') : '—'), 'date' => AdOrder::day($payment->decided_at)]) }}</span></dd>
                        @endif
                    </dl>
                </section>
            @endforeach
        </div>

        <div class="space-y-4 lg:col-span-2">
            @if ($order->back_state !== null)
                <section class="card">
                    <h2 class="font-semibold">{{ __('ad_boosts.admin.back_title') }}</h2>
                    <p class="mt-1 text-sm">{{ __('ad_boosts.admin.back_line', ['amount' => Money::show((int) $order->back_paisa), 'why' => __('ad_boosts.back_why.'.$order->back_why), 'date' => AdOrder::day($order->back_at)]) }}</p>
                    @if ($order->back_state === AdOrder::REFUND)
                        <p class="mt-1 text-sm text-gray-600">{{ __('ad_boosts.admin.back_online') }} @allowed('admin.online_payment.view')<a href="{{ route('admin.online_payments.refunds') }}" class="text-indigo-700 hover:underline">{{ __('ad_boosts.admin.back_link') }}</a>@endallowed</p>
                    @elseif ($order->back_done_at)
                        <p class="mt-1 text-sm text-gray-600">{{ __('ad_boosts.admin.back_'.$order->back_state, ['note' => $order->back_note, 'name' => $order->backBy?->name, 'date' => AdOrder::day($order->back_done_at)]) }}</p>
                    @endif
                </section>
            @endif
            @if ($order->back_state === AdOrder::DUE && $may)
                <form method="POST" action="{{ route('admin.ad_orders.give_back', $order) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('ad_boosts.admin.give_title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('ad_boosts.admin.give_help', ['amount' => Money::show((int) $order->back_paisa)]) }}</p>
                    <x-form.text name="reference" :label="__('ad_boosts.admin.reference')" required maxlength="200" />
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-4">{{ __('ad_boosts.admin.give_button') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.ad_orders.waive', $order) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('ad_boosts.admin.waive_title') }}</h2>
                    <x-form.textarea name="waive_reason" :label="__('ad_boosts.admin.waive_reason')" required maxlength="200" />
                    <button type="submit" class="btn-secondary mt-4">{{ __('ad_boosts.admin.waive_button') }}</button>
                </form>
            @endif
            @if ($pending && $may)
                <form method="POST" action="{{ route('admin.ad_orders.approve', $order) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('sms_payments.approve_title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('ad_boosts.admin.approve_help') }}</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.number name="amount_received" :label="__('sms_payments.amount_received')" :value="Money::toTaka($order->total_paisa)" required :decimals="2" />
                        <x-form.text name="txn_id_corrected" :label="__('sms_payments.txn_id_corrected')" maxlength="30" :help="__('sms_payments.txn_corrected_help')" />
                        <x-form.text name="note" :label="__('invoice_payments.fields.note')" maxlength="200" />
                    </div>
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-4">{{ __('sms_payments.approve_button') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.ad_orders.reject', $order) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('sms_payments.reject_title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('ad_boosts.admin.reject_help') }}</p>
                    <x-form.textarea name="reject_reason" :label="__('sms_payments.reject_reason')" required maxlength="200" />
                    <button type="submit" class="btn-secondary mt-4">{{ __('sms_payments.reject_button') }}</button>
                </form>
            @endif
        </div>
    </div>
</x-layouts.admin>
