{{-- M80.05 Where the price offer of a talk stands, and what this side can do. Needs $chat, $offer (AdOffer), $viewer, $shut (why nothing can be done, or null) and $shown (the ad can be seen). Added by hand (batch 20). --}}
@php
    use App\Modules\AdChats\Models\AdOffer; use App\Modules\AdChats\Support\AdOffers;
    $poster = $viewer === 'poster'; $price = AdOffers::taka($offer->state === AdOffer::OPEN || $offer->state === AdOffer::NO ? $offer->price_paisa : $offer->agreedPaisa());
    $post = fn (string $name) => route('account.ad_chats.'.$name, $chat);
@endphp
<section id="offer" class="rounded-xl border border-violet-200 bg-violet-50 p-4 text-sm">
    <h2 class="font-semibold text-violet-900">{{ __('ad_chat.offer.title') }}</h2>
    @error('offer')<p class="error">{{ $message }}</p>@enderror
    <p class="mt-1 text-gray-900">{{ match ($offer->state) {
        AdOffer::OPEN => __('ad_chat.offer.'.($poster ? 'waits_you' : 'waits_them'), ['price' => $price, 'name' => $chat->nameOf('buyer')]),
        AdOffer::OTHER => __('ad_chat.offer.'.($poster ? 'other_them' : 'other_you'), ['price' => $price]),
        AdOffer::YES => __('ad_chat.offer.was_yes', ['price' => $price]),
        default => __('ad_chat.offer.was_no', ['price' => $price]),
    } }}</p>
    @if ($offer->state === AdOffer::YES)<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 font-medium text-amber-900">{{ __('ad_chat.offer.meet') }}</p>@endif
    @if ($shut === null && $poster && $offer->state === AdOffer::OPEN)
        <div class="mt-3 flex flex-wrap items-start gap-2">
            <form method="POST" action="{{ $post('answer') }}">@csrf<button type="submit" name="answer" value="yes" class="btn-primary">{{ __('ad_chat.offer.yes') }}</button></form>
            <form method="POST" action="{{ $post('answer') }}">@csrf<button type="submit" name="answer" value="no" class="btn-secondary">{{ __('ad_chat.offer.no') }}</button></form>
            <details class="w-full" @if ($errors->has('other')) open @endif>
                <summary class="cursor-pointer font-medium text-violet-900">{{ __('ad_chat.offer.other') }}</summary>
                <form method="POST" action="{{ $post('answer') }}" class="mt-2 max-w-xs space-y-2" novalidate>
                    @csrf
                    <input type="hidden" name="answer" value="other">
                    <x-form.number name="other" :label="__('ad_chat.offer.other_price')" :decimals="0" required />
                    <button type="submit" class="btn-primary">{{ __('ad_chat.offer.send') }}</button>
                </form>
            </details>
        </div>
    @elseif (! $poster)
        <div class="mt-3 flex flex-wrap gap-2">
            @if ($shut === null && $offer->state === AdOffer::OTHER)<form method="POST" action="{{ $post('agree') }}">@csrf<button type="submit" class="btn-primary">{{ __('ad_chat.offer.agree') }}</button></form>@endif
            @if (in_array($offer->state, [AdOffer::OPEN, AdOffer::OTHER], true))<form method="POST" action="{{ $post('take_back') }}">@csrf<button type="submit" class="btn-secondary">{{ __('ad_chat.offer.take_back') }}</button></form>@endif
            @if ($shut === null && $shown && $offer->state !== AdOffer::YES)<a href="{{ route('ads.show', $chat->ad->slug) }}#contact" class="btn-secondary">{{ __('ad_chat.offer.new') }}</a>@endif
        </div>
    @endif
</section>
