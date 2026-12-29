{{-- M73.02, M74.02 On the page of a voucher: the receipt it belongs to. Needs $voucher. Added by hand (batch 43). --}}
@php $eduReceipt = \App\Modules\EduFees\Support\Receipts::ofVoucher($voucher); @endphp
@if ($eduReceipt)@allowed(\App\Modules\EduStudents\Support\Houses::key($eduReceipt->house, 'fee.view'))<p class="mb-4 mt-2 text-sm"><a href="{{ \App\Modules\EduStudents\Support\Houses::route($eduReceipt->house, 'fees.receipt', $eduReceipt) }}" class="underline">{{ __('edu_fees.mark') }}</a></p>@endallowed @endif
