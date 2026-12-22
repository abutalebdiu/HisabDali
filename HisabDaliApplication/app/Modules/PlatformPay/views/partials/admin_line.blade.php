{{-- M32.05 On the admin's page of one payment: it came through a payment company, with the link to it. Needs $row. Added by hand (batch 16). --}}
@if ($row->isOnline())
    <dt class="text-gray-500">{{ __('platform_pay.online') }}</dt>
    <dd>
        @if (\App\Support\Access\Access::allows('admin.online_payment.view'))<a href="{{ route('admin.online_payments.show', $row->onlinePayment->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $row->onlinePayment->number }}</a>
        @else<span class="font-mono">{{ $row->onlinePayment->number }}</span>@endif
        @if ($row->onlinePayment->sandbox)<span class="block text-xs text-amber-800">{{ __('online_payment.sandbox') }}</span>@endif
    </dd>
@endif
