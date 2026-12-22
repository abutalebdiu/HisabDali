{{-- M22.04 SMS about orders, the newest first. Needs $rows and $admin (who paid and the seller are shown). Added by hand (batch 15). --}}
@php use App\Support\Display; @endphp
@if ($rows->isEmpty())
    <p class="card text-gray-600">{{ __('order_messages.none') }}</p>
@else
    <div class="card overflow-x-auto p-0">
        <table class="table">
            <thead><tr>@foreach ($admin ? ['when', 'order', 'event', 'payer', 'status'] : ['when', 'order', 'event', 'payer', 'status', 'body'] as $column)<th>{{ __('order_messages.columns.'.$column) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td class="whitespace-nowrap">{{ Display::digits(($row->sent_at ?? $row->scheduled_for ?? $row->created_at)->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</td>
                        <td>@if ($admin)<span class="font-mono">{{ $row->order?->number }}</span><span class="block text-xs text-gray-500">{{ $row->business?->name }}</span>@else<a href="{{ route('panel.seller_orders.show', $row->seller_order_id) }}" class="btn-link !px-0 font-mono">{{ $row->order?->number }}</a>@endif</td>
                        <td>{{ $row->eventLabel() }}</td>
                        <td class="whitespace-nowrap">{{ __('order_messages.payers.'.$row->payer) }}<span class="block text-xs text-gray-500">{{ __('order_messages.one_sms', ['count' => Display::number($row->segments)]) }}</span></td>
                        <td>{{ $row->statusText() }}</td>
                        @unless ($admin)<td class="min-w-48 text-gray-600">{{ $row->body }}</td>@endunless
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
