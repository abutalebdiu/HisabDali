{{-- M48.03 On the page of a voucher: the person of the pay it is about. Needs $voucher. Added by hand (batch 30). --}}
@php $row = \App\Modules\MosquePay\Support\PayKeeper::rowOf($voucher); @endphp
@if ($row)@allowed('community.mosque.pay.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.mosque_pay.person', $row->staff_id) }}" class="underline">{{ $row->staff->name() }}: {{ __('mosque_pay.title') }}</a></p>@endallowed @endif
