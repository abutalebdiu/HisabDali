{{-- M81.09 Paid, let off and still to pay, under the lines of a bill. Needs $bill. Added by hand (batch 23). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
@if ($bill->total_paisa > 0)
    <dl class="mt-1 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm">
        @if ($bill->paid_paisa > 0)<dt class="text-gray-600">{{ __('service_bill.paid') }}</dt><dd class="text-right">{{ Money::show($bill->paid_paisa) }}</dd>@endif
        @if ($bill->let_off_paisa > 0)<dt class="text-gray-600">{{ __('service_bill.let_off') }}</dt><dd class="text-right">{{ Money::show($bill->let_off_paisa) }}</dd>@endif
        @if ($bill->isOpen())<dt class="font-semibold text-gray-900">{{ __('service_bill.left') }}</dt><dd class="text-right font-semibold text-gray-900">{{ Money::show($bill->left()) }}</dd>@endif
    </dl>
@endif
