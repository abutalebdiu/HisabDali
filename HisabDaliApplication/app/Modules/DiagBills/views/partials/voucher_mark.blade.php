{{-- M77.02 On the page of a voucher: the bill it belongs to. Needs $voucher. Added by hand (batch 45). --}}
@php $diagMoney = \App\Modules\DiagBills\Support\Bills::ofVoucher($voucher); @endphp
@if ($diagMoney)@allowed('health.diagnostic.bill.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.diag_bills.show', $diagMoney->bill_id) }}" class="underline">{{ __('diag_bills.mark') }}</a></p>@endallowed @endif
