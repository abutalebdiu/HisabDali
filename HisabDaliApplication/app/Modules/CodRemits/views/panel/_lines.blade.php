{{-- M18.07 The orders of a remit with what came. Needs $remit; $plain = true on the printed sheet. Added by hand (batch 16). --}}
@php use App\Modules\Ledger\Support\Money; $plain ??= false; @endphp
<table @class(['table' => ! $plain])>
    <thead><tr><th>{{ __('cod_remit.order') }}</th><th>{{ __('cod_remit.buyer') }}</th><th class="r text-right">{{ __('cod_remit.sums.expected') }}</th><th class="r text-right">{{ __('cod_remit.sums.handed') }}</th><th class="r text-right">{{ __('cod_remit.fields.charge') }}</th><th>{{ __('cod_remit.if_not_same') }}</th></tr></thead>
    <tbody>
        @foreach ($remit->lines as $line)
            <tr>
                <td class="whitespace-nowrap font-mono">@if ($plain){{ $line->order?->number }}@else<a href="{{ route('panel.seller_orders.show', $line->seller_order_id) }}" class="btn-link !px-0">{{ $line->order?->number }}</a>@endif</td>
                <td>{{ $line->order?->buyer_name }}@if ($line->order?->tracking_no)<span class="block text-xs text-gray-500">{{ $line->order->tracking_no }}</span>@endif</td>
                <td class="r whitespace-nowrap text-right">{{ Money::show($line->expected_paisa) }}</td>
                <td class="r whitespace-nowrap text-right">{{ Money::show($line->handed_paisa) }}</td>
                <td class="r whitespace-nowrap text-right">{{ Money::show($line->charge_paisa) }}</td>
                <td>@if ($line->shortPaisa() > 0){{ __('cod_remit.short_by', ['amount' => Money::show($line->shortPaisa())]) }}@if ($line->reason) · {{ __('cod_remit.reasons.'.$line->reason) }}@endif @elseif ($line->extraPaisa() > 0){{ __('cod_remit.more_by', ['amount' => Money::show($line->extraPaisa())]) }}@endif @if ($line->note)<span class="block text-xs text-gray-500">{{ $line->note }}</span>@endif</td>
            </tr>
        @endforeach
    </tbody>
</table>
