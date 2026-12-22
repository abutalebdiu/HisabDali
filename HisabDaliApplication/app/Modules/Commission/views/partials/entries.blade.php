{{-- M18.05 The lines of a seller's account, newest first, for both sides; $orderLinks (admin only, batch 15) links the order. Added by hand (batch 14). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp
@if ($entries->isEmpty())
    <p class="text-sm text-gray-600">{{ __('seller_dues.ledger.empty') }}</p>
@else
    <div class="overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('seller_dues.ledger.date') }}</th>
                    <th>{{ __('seller_dues.ledger.what') }}</th>
                    <th class="text-right">{{ __('seller_dues.ledger.amount') }}</th>
                    <th class="text-right">{{ __('seller_dues.ledger.after') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td class="whitespace-nowrap">{{ Display::date($entry->entry_on) }}</td>
                        <td>{{ $entry->kindLabel() }}<span class="block text-xs text-gray-500">@if (($orderLinks ?? false) && $entry->order)<a href="{{ route('admin.shop_orders.show', $entry->order->number) }}" class="text-indigo-700 hover:underline">{{ $entry->about() }}</a>@else{{ $entry->about() }}@endif</span></td>
                        <td @class(['text-right whitespace-nowrap', 'text-emerald-700' => $entry->amount_paisa < 0])>{{ $entry->amount_paisa > 0 ? '+' : '−' }} {{ Money::show(abs($entry->amount_paisa)) }}</td>
                        <td class="text-right whitespace-nowrap">{{ $entry->balance_after_paisa < 0 ? '− ' : '' }}{{ Money::show(abs($entry->balance_after_paisa)) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $entries->links() }}</div>
@endif
