{{-- M81.11 What a month brought, as one sum that can be followed line by line. Needs $figures (ServiceMoney::figures). Added by hand (batch 23). --}}
@php
    use App\Modules\Ledger\Support\Money;
    $minus = array_filter(['let_off' => $figures['let_off'], 'commission' => $figures['commission'], 'vat' => $figures['vat'], 'job_fee' => $figures['job_fee'], 'monthly_fee' => $figures['monthly_fee']]);
@endphp
<dl class="text-sm">
    <div class="flex justify-between gap-3 py-1.5"><dt>{{ __('service_books.money.own') }}</dt><dd class="font-medium">{{ Money::show($figures['own']) }}</dd></div>
    @foreach ($minus as $key => $paisa)
        <div class="flex justify-between gap-3 py-1.5 text-gray-600"><dt>{{ __('service_books.money.'.$key) }}</dt><dd class="whitespace-nowrap">− {{ Money::show($paisa) }}</dd></div>
    @endforeach
    <div class="flex justify-between gap-3 border-t border-gray-200 py-2 text-base font-semibold"><dt>{{ __('service_books.money.stays') }}</dt><dd class="whitespace-nowrap">@if ($figures['stays'] < 0)− @endif{{ Money::show($figures['stays']) }}</dd></div>
</dl>
<p class="mt-1 text-xs text-gray-600">{{ __('service_books.money.stays_note') }}@if ($figures['buyer_fee'] > 0) {{ __('service_books.money.buyer_fee', ['amount' => Money::show($figures['buyer_fee'])]) }}@endif</p>
