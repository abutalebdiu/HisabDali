{{-- M51.02 On the page of a voucher: the gift it belongs to. Needs $voucher. Added by hand (batch 31). --}}
@php $gift = \App\Modules\ClubGifts\Models\ClubGift::query()->where('voucher_id', $voucher->getKey())->first(); @endphp
@if ($gift !== null)@allowed('community.club.gift.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.club_gifts.show', $gift) }}" class="underline">{{ $gift->kindLabel() }}: {{ __('club_gifts.actions.print') }}</a></p>@endallowed @endif
