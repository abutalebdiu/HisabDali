{{-- M18.11 The orders in a payout. Needs $payout with holds.order, $link (route name). Added by hand (batch 16). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\PaymentHold; use App\Modules\OnlinePayments\Support\Holds; @endphp
<div class="card overflow-x-auto p-0">
    <table class="table">
        <thead><tr><th>{{ __('online_payment.fields.order') }}</th><th class="text-right">{{ __('online_payment.fields.left') }}</th><th class="text-right">{{ __('online_payment.fields.kept') }}</th><th class="text-right">{{ __('online_payment.fields.net') }}</th></tr></thead>
        <tbody>
            @foreach ($payout->holds as $hold)
                @php
                    $sent = $hold->state === PaymentHold::RELEASED;
                    $net = $sent ? $hold->released_paisa : Holds::figures($hold)['net'];
                    $why = $sent ? null : Holds::whyNot($hold);
                @endphp
                <tr>
                    <td><a href="{{ $link === 'admin' ? route('admin.shop_orders.show', $hold->order->number) : route('panel.seller_orders.show', $hold->seller_order_id) }}" class="btn-link !px-0 font-mono">{{ $hold->order->number }}</a>@if ($why !== null)<span class="block text-xs text-amber-800">{{ __('online_payment.not_yet.'.$why) }}</span>@endif</td>
                    <td class="whitespace-nowrap text-right">{{ Money::show($hold->left()) }}</td>
                    <td class="whitespace-nowrap text-right">{{ Money::show($hold->left() - $net) }}</td>
                    <td class="whitespace-nowrap text-right font-medium">{{ Money::show($net) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
