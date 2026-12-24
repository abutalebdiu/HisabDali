{{-- M48.02 On the page of a voucher: the gift it belongs to. Needs $voucher. Added by hand (batch 30). --}}
@php $gift = \App\Modules\MosqueDonations\Models\MosqueDonation::query()->where('voucher_id', $voucher->getKey())->first(); @endphp
@if ($gift !== null)@allowed('community.mosque.donation.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.mosque_donations.show', $gift) }}" class="underline">{{ $gift->kindLabel() }}: {{ __('mosque_donations.actions.print') }}</a></p>@endallowed @endif
