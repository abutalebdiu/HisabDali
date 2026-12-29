{{-- M67.05 On the page of a voucher: the maker it is about, for who may see wages. Needs $voucher. Added by hand (batch 40). --}}
@allowed('commerce.bakery.wage.view') @php $who = \App\Modules\BakerWages\Support\WageKeeper::partyId($voucher); @endphp
@if ($who)<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.baker_wages.person', $who) }}" class="underline">{{ __('baker_wages.title') }}</a></p>@endif @endallowed
