{{-- M70.03, M71.03, M72.03 On the page of a voucher: whose wages it is about, for who may see the wages of that trade. Needs $voucher. Added by hand (batch 42). --}}
@php $markTrade = \App\Modules\WorkWages\Support\Trades::get((string) \App\Modules\WorkWages\Support\Trades::ofVoucher($voucher->voucher_type)); @endphp
@allowed($markTrade['area'].'.wage.view') @php $who = \App\Modules\WorkWages\Support\WageKeeper::partyId($voucher); @endphp
@if ($who)<p class="mb-4 mt-2 text-sm"><a href="{{ route($markTrade['route'].'person', $who) }}" class="underline">{{ __('work_wages.title') }}</a></p>@endif @endallowed
