{{-- M81.09 The lines of a bill, or of what it would be: what, how much of it, at what price, and the sum. Labour and parts stand on lines of their own. Needs $lines (ServiceBillLine) and $total (paisa). Added by hand (batch 23). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<table class="w-full text-sm">
    <tbody>
        @foreach ($lines as $line)
            <tr class="border-t border-gray-100 align-top">
                <td class="py-2 pr-3 text-gray-900">{{ $line->label() }}
                    @if (in_array($line->kind, ['labour', 'part'], true))<span class="ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-600">{{ __('service_bill.kinds.'.$line->kind) }}</span>@endif
                    @if ($line->qtyLabel() !== '')<span class="block text-xs text-gray-500">{{ $line->qtyLabel() }} × {{ Money::show($line->unit_paisa) }}</span>@endif
                </td>
                <td class="whitespace-nowrap py-2 text-right text-gray-900">{{ Money::show($line->amount_paisa) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot><tr class="border-t border-gray-300 font-semibold text-gray-900"><td class="py-2 pr-3">{{ __('service_bill.total') }}</td><td class="whitespace-nowrap py-2 text-right">{{ Money::show($total) }}</td></tr></tfoot>
</table>
