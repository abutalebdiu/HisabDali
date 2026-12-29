{{-- M73.05 On the page of a voucher: the gift it belongs to. Needs $voucher. Added by hand (batch 43). --}}
@php $gift = \App\Modules\SchoolGifts\Models\SchoolGift::query()->where('voucher_id', $voucher->getKey())->first(); @endphp
@if ($gift !== null)@allowed('education.school.gift.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.school_gifts.show', $gift) }}" class="underline">{{ $gift->kindLabel() }}: {{ __('school_gifts.actions.print') }}</a></p>@endallowed @endif
