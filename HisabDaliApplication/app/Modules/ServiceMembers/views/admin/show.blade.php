{{-- M81.16 One membership for the admin: the payment to compare, when it runs, what it saved, ending it and money to give back. Needs $order, $pending, $unused (MemberOrders::unused, or null), $saved (sums, or null). Added by hand (batch 48). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceMembers\Models\ServiceMembership as M; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.service_member.update');
@endphp
<x-layouts.admin :title="$order->number">
    @include('service_members::admin.nav', ['at' => 'members'])
    <a href="{{ route('admin.service_members.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('service_members.admin.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold"><span class="font-mono">{{ $order->number }}</span> @include('service_members::partials.stage')</h1>
    @error('state')<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4">
            <section class="card">
                <dl class="grid grid-cols-[7rem_1fr] gap-x-4 gap-y-2 text-sm">
                    <dt class="text-gray-500">{{ __('service_members.admin.person') }}</dt><dd>{{ $order->user?->name }}@if ($order->service_office_id)<span class="block text-xs text-gray-600">{{ __('service_members.admin.office') }}</span>@endif</dd>
                    <dt class="text-gray-500">{{ __('service_members.admin.what') }}</dt><dd>{{ $order->what() }}@foreach ($order->gives() as $what)<span class="block text-xs text-gray-600">{{ __('service_members.gives.'.$what.'.title') }}</span>@endforeach</dd>
                    <dt class="text-gray-500">{{ __('service_members.order.total') }}</dt><dd class="font-semibold">{{ $order->totalText() }}</dd>
                    <dt class="text-gray-500">{{ __('service_members.admin.ordered') }}</dt><dd>{{ M::day($order->created_at) }}</dd>
                    @if ($order->paid_at)<dt class="text-gray-500">{{ __('service_members.admin.paid') }}</dt><dd>{{ M::day($order->paid_at) }}</dd>
                    <dt class="text-gray-500">{{ __('service_members.order.runs') }}</dt><dd>{{ M::day($order->starts_on) }} – {{ M::day($order->ends_on) }}</dd>@endif
                    @if ($saved)<dt class="text-gray-500">{{ __('service_members.saved.title') }}</dt><dd>{{ Money::show($saved['sum']) }}</dd>@endif
                    @if ($order->cancelled_at)<dt class="text-gray-500">{{ __('service_members.stages.cancelled') }}</dt><dd>{{ M::day($order->cancelled_at) }}<span class="block text-xs text-gray-500">{{ __('service_members.cancel_why.'.$order->cancel_reason) }}</span></dd>@endif
                </dl>
            </section>
            @foreach ($order->payments as $payment)
                <section class="card">
                    <h2 class="mb-2 text-sm font-semibold">{{ __('service_members.payment_states.'.$payment->status) }}</h2>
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
                                <span class="block text-xs text-gray-500">{{ __('sms_payments.decided_by', ['name' => $payment->decider?->name ?? ($payment->isOnline() ? __('platform_pay.by_company') : '—'), 'date' => M::day($payment->decided_at)]) }}</span></dd>
                        @endif
                    </dl>
                </section>
            @endforeach
        </div>

        <div class="space-y-4 lg:col-span-2">
            @if ($order->back_state !== null)
                <section class="card">
                    <h2 class="font-semibold">{{ __('service_members.admin.back_title') }}</h2>
                    <p class="mt-1 text-sm">{{ __('service_members.back.'.$order->back_state, ['back' => Money::show((int) $order->back_paisa), 'months' => Display::number($order->back_months), 'why' => (string) $order->back_why, 'note' => (string) $order->back_note, 'until' => M::day($order->ended_on)]) }}</p>
                    @if ($order->back_done_at)<p class="mt-1 text-xs text-gray-500">{{ $order->backBy?->name }}, {{ M::day($order->back_done_at) }}</p>@endif
                </section>
            @endif
            @if ($order->back_state === M::DUE && $may)
                <form method="POST" action="{{ route('admin.service_members.give_back', $order) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('service_members.admin.give_title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('service_members.admin.give_help', ['amount' => Money::show((int) $order->back_paisa)]) }}</p>
                    <x-form.text name="reference" :label="__('service_members.admin.reference')" required maxlength="200" />
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-4">{{ __('service_members.admin.give_button') }}</button>
                </form>
            @endif
            @if ($unused && $unused['paisa'] > 0 && $may)
                <details class="card" @if ($errors->has('end_reason')) open @endif>
                    <summary class="cursor-pointer font-semibold">{{ __('service_members.admin.end_title') }}</summary>
                    <p class="mt-2 mb-4 text-sm text-gray-600">{{ __('service_members.admin.end_help', ['months' => Display::number($unused['months']), 'amount' => Money::show($unused['paisa']), 'until' => M::day($unused['until'])]) }}</p>
                    <form method="POST" action="{{ route('admin.service_members.end', $order) }}" novalidate>
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="seen" value="{{ $unused['paisa'] }}">
                        <x-form.textarea name="end_reason" :label="__('service_members.admin.end_reason')" required maxlength="200" />
                        <button type="submit" class="btn-danger mt-4">{{ __('service_members.admin.end_button') }}</button>
                    </form>
                </details>
            @endif
            @if ($pending && $may)
                <form method="POST" action="{{ route('admin.service_members.approve', $order) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('sms_payments.approve_title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('service_members.admin.approve_help') }}</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.number name="amount_received" :label="__('sms_payments.amount_received')" :value="Money::toTaka($order->total_paisa)" required :decimals="2" />
                        <x-form.text name="txn_id_corrected" :label="__('sms_payments.txn_id_corrected')" maxlength="30" :help="__('sms_payments.txn_corrected_help')" />
                        <x-form.text name="note" :label="__('invoice_payments.fields.note')" maxlength="200" />
                    </div>
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-4">{{ __('sms_payments.approve_button') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.service_members.reject', $order) }}" class="card" novalidate>
                    @csrf
                    @method('PATCH')
                    <h2 class="font-semibold">{{ __('sms_payments.reject_title') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('service_members.admin.reject_help') }}</p>
                    <x-form.textarea name="reject_reason" :label="__('sms_payments.reject_reason')" required maxlength="200" />
                    <button type="submit" class="btn-secondary mt-4">{{ __('sms_payments.reject_button') }}</button>
                </form>
            @endif
        </div>
    </div>
</x-layouts.admin>
