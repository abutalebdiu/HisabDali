{{-- M81.09 What was written as taken for a bill, and when; what was taken back stands struck out. Needs $bill (payments); $undo = the provider may take one back. Added by hand (batch 23). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; @endphp
@if ($bill->payments->isNotEmpty())
    <h3 class="mt-4 text-sm font-medium text-gray-900">{{ __('service_bill.payments') }}</h3>
    <ul class="mt-1 divide-y divide-gray-100 text-sm">
        @foreach ($bill->payments as $payment)
            <li class="py-2">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <span @class(['text-gray-900', 'line-through !text-gray-500' => $payment->undone_at])>{{ __('service_bill.methods.'.$payment->method) }}@if ($payment->reference) · <span class="break-all font-mono text-xs">{{ $payment->reference }}</span>@endif</span>
                    <span @class(['whitespace-nowrap font-medium', 'line-through !text-gray-500' => $payment->undone_at])>{{ Money::show($payment->amount_paisa) }}</span>
                </div>
                <p class="text-xs text-gray-500">{{ W::time($payment->taken_at) }}@if ($payment->undone_at) · {{ __('service_bill.undone_at', ['time' => W::time($payment->undone_at)]) }}@endif</p>
                @if (($undo ?? false) && $payment->undone_at === null && $payment->method !== 'online')
                    <details class="mt-1">
                        <summary class="cursor-pointer text-xs text-gray-600 underline">{{ __('service_bill.panel.undo') }}</summary>
                        <form method="POST" action="{{ route('panel.service_bills.undo', [$bill->booking->number, $payment->getKey()]) }}" class="mt-2 max-w-sm space-y-2" novalidate>
                            @csrf
                            <p class="text-xs text-gray-600">{{ __('service_bill.panel.undo_note') }}</p>
                            <x-form.text name="undo_why" :id="'undo_why_'.$loop->index" :label="__('service_bill.fields.undo_why')" required maxlength="250" />
                            <button type="submit" class="btn-danger">{{ __('service_bill.panel.undo_sure') }}</button>
                        </form>
                    </details>
                @endif
            </li>
        @endforeach
    </ul>
@endif
