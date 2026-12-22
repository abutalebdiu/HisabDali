{{-- M18.04 Money that goes back to buyers (admin). Needs $refunds, $due, $tab. Added by hand (batch 15). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\PaymentRefund; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
@endphp
<x-layouts.admin :title="__('online_payment.nav.refunds')">
    @include('online_payments::partials.nav', ['active' => 'refunds'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('online_payment.nav.refunds') }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('online_payment.refunds_intro') }}</p>
    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        @foreach (['due', 'done'] as $key)
            <a href="{{ route('admin.online_payments.refunds', ['show' => $key]) }}" @class(['whitespace-nowrap rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $tab !== $key])>{{ __('online_payment.refund_states.'.$key) }}@if ($key === 'due') · {{ Money::show($due) }}@endif</a>
        @endforeach
    </div>
    @if ($refunds->isEmpty())
        <p class="card text-gray-600">{{ __('online_payment.empty_refunds') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('online_payment.fields.number') }}</th><th>{{ __('online_payment.fields.order') }}</th><th>{{ __('online_payment.fields.why') }}</th><th class="text-right">{{ __('online_payment.fields.amount') }}</th><th>{{ __('online_payment.fields.txn_id') }}</th><th>{{ __('online_payment.fields.'.($tab === 'due' ? 'due_by' : 'sent_on')) }}</th></tr></thead>
                <tbody>
                    @foreach ($refunds as $refund)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('admin.online_payments.show', $refund->payment->number) }}" class="btn-link !px-0 font-mono !text-indigo-700">{{ $refund->payment->number }}</a><span class="block text-xs text-gray-500">{{ $refund->payment->gatewayLabel() }}</span></td>
                            <td class="whitespace-nowrap font-mono">{{ $refund->order?->number ?? $refund->payment->shopOrder?->number }}</td>
                            <td>{{ __('online_payment.reasons.'.$refund->reason) }}</td>
                            <td class="whitespace-nowrap text-right font-medium">{{ Money::show($refund->amount_paisa) }}</td>
                            <td class="font-mono">{{ $refund->payment->txn_id }}</td>
                            <td>
                                @if ($refund->state === PaymentRefund::DONE){{ Display::digits($refund->sent_on->format('d-m-Y')) }} · <span class="font-mono">{{ $refund->reference }}</span>
                                @else
                                    <span @class(['font-medium text-red-700' => $refund->isLate()])>{{ $time($refund->due_by) }}@if ($refund->isLate()) ({{ __('online_payment.late') }})@endif</span>
                                    @allowed('admin.online_payment.settle')
                                    @include('online_payments::partials.sent', ['action' => route('admin.online_payments.refunded', $refund->id), 'button' => __('online_payment.refund'), 'id' => $refund->id, 'confirm' => __('online_payment.refund_help')])
                                    @endallowed
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $refunds->links() }}</div>
    @endif
</x-layouts.admin>
