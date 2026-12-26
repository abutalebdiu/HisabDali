{{-- M62.04 On the page of a voucher: the tailor it is about, for who may see wages. Needs $voucher. Added by hand (batch 38). --}}
@allowed('commerce.tailoring.wage.view') @php $who = \App\Modules\TailorWages\Support\WageKeeper::partyId($voucher); @endphp
@if ($who)<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.tailor_wages.person', $who) }}" class="underline">{{ __('tailor_wages.title') }}</a></p>@endif @endallowed
