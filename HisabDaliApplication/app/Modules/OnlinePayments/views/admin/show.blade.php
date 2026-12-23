{{-- M18.03 One online payment with its history (admin). Needs $payment. Added by hand (batch 15). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\OnlinePayment; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i:s')) : '—';
@endphp
<x-layouts.admin :title="$payment->number">
    @include('online_payments::partials.nav', ['active' => 'payments'])
    <h1 class="mb-4 font-mono text-xl font-semibold sm:text-2xl">{{ $payment->number }}</h1>
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card">
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">{{ __('online_payment.fields.state') }}</dt><dd class="font-medium">{{ $payment->stateLabel() }}@if ($payment->problem)<span class="block text-xs text-amber-800">{{ __('online_payment.problems.'.$payment->problem) }}</span>@endif</dd></div>
                <div><dt class="text-gray-500">{{ __('online_payment.fields.amount') }}</dt><dd class="font-medium">{{ Money::show($payment->amount_paisa) }}</dd></div>
                <div><dt class="text-gray-500">{{ __('online_payment.fields.way') }}</dt><dd>{{ $payment->gatewayLabel() }}@if ($payment->sandbox) ({{ __('online_payment.sandbox') }})@endif</dd></div>
                <div><dt class="text-gray-500">{{ __('online_payment.fields.received') }}</dt><dd>{{ $payment->received_paisa === null ? '—' : Money::show($payment->received_paisa) }}</dd></div>
                <div><dt class="text-gray-500">{{ __('online_payment.fields.txn_id') }}</dt><dd class="break-all font-mono">{{ $payment->txn_id ?? '—' }}</dd></div>
                @php $aboutUrl = \App\Modules\OnlinePayments\Purposes\Purposes::of($payment)->adminUrl($payment); @endphp
                <div><dt class="text-gray-500">{{ $payment->purposeLabel() }}</dt><dd class="font-mono">@if ($aboutUrl)<a href="{{ $aboutUrl }}" class="btn-link !px-0 !text-indigo-700">{{ $payment->about() }}</a>@else{{ $payment->about() }}@endif</dd></div>
                @if ($payment->decision_note)<div class="sm:col-span-2"><dt class="text-gray-500">{{ __('online_payment.fields.note') }}</dt><dd>{{ $payment->decision_note }}</dd></div>@endif
            </dl>
        </section>

        <div class="space-y-4">
            @allowed('admin.online_payment.settle')
            @if ($payment->state === OnlinePayment::REVIEW)
                <section class="card">
                    <h2 class="font-semibold">{{ __('online_payment.decide.title') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('online_payment.decide.help') }}</p>
                    <form method="POST" action="{{ route('admin.online_payments.decide', $payment->number) }}" class="mt-3 space-y-3" novalidate>
                        @csrf
                        <x-form.select name="decision" :label="__('online_payment.fields.decision')" :options="__('online_payment.decide.options')" required />
                        <x-form.textarea name="note" :label="__('online_payment.fields.note')" maxlength="300" rows="2" required />
                        <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>
                    </form>
                </section>
            @elseif (! $payment->isPaid())
                <form method="POST" action="{{ route('admin.online_payments.ask', $payment->number) }}" class="card">
                    @csrf
                    <p class="text-sm text-gray-600">{{ __('online_payment.ask_help') }}</p>
                    <button type="submit" class="btn-secondary mt-3">{{ __('online_payment.ask') }}</button>
                </form>
            @endif
            @endallowed

            @if ($payment->holds->isNotEmpty() || $payment->refunds->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="mb-2 font-semibold">{{ __('online_payment.where') }}</h2>
                    <ul class="space-y-1">
                        @foreach ($payment->holds as $hold)<li class="flex flex-wrap justify-between gap-2"><span>@if ($url = $hold->adminUrl())<a href="{{ $url }}" class="btn-link !px-0 font-mono !text-indigo-700">{{ $hold->number() }}</a>@else<span class="font-mono">{{ $hold->number() }}</span>@endif {{ __('online_payment.hold_states.'.$hold->state) }}</span><span>{{ Money::show($hold->left()) }}</span></li>@endforeach
                        @foreach ($payment->refunds as $refund)<li class="flex flex-wrap justify-between gap-2"><span>{{ $refund->order?->number }} {{ __('online_payment.refund_states.'.$refund->state) }}: {{ $refund->reasonText() }}</span><span>{{ Money::show($refund->amount_paisa) }}</span></li>@endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>

    <section class="card mt-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('online_payment.history') }}</h2>
        <ol class="divide-y divide-gray-100">
            @foreach ($payment->events as $event)
                <li class="py-2"><span class="font-medium">{{ __('online_payment.sources.'.$event->source) }}</span>@if ($event->outcome) · {{ __('online_payment.outcomes.'.$event->outcome) }}@endif <span class="text-xs text-gray-500">{{ $time($event->created_at) }}</span>
                    @if ($event->data)<span class="block break-all font-mono text-xs text-gray-600">{{ collect($event->data)->map(fn ($v, $k) => $k.'='.(is_scalar($v) ? $v : json_encode($v)))->implode(', ') }}</span>@endif</li>
            @endforeach
        </ol>
    </section>
</x-layouts.admin>
