{{-- M48.03 On the page of a voucher: the person of the pay it is about. Needs $voucher. Added by hand (batch 30). --}}
@php use App\Modules\MosquePay\Support\PayHouses; $row = \App\Modules\MosquePay\Support\PayKeeper::rowOf($voucher); @endphp
@if ($row)@if (PayHouses::allows('view'))<p class="mb-4 mt-2 text-sm"><a href="{{ PayHouses::route('person', $row->staff_id) }}" class="underline">{{ $row->staff->name() }}: {{ PayHouses::say('title') }}</a></p>@endif @endif
