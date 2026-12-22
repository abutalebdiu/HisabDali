{{-- M16.05 One offer for the buyer. Needs $offer, $steps, $paper (address of the quotation or null), $left (prices they may still name). Added by hand (batch 17). --}}
@php
    use App\Support\Display;
    $time = Display::digits($offer->valid_until->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
    $mine = $offer->waitsOn('buyer');
    $canBuy = $offer->isLive() && $offer->lines->contains(fn ($l) => $l->agreed && $l->used_at === null && $l->online_listing_variant_id !== null);
@endphp
<x-layouts.shop :title="$offer->number">
    <div class="mx-auto max-w-3xl space-y-5">
        <a href="{{ route('account.offers.index') }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ __('price_offer.mine') }}</a>
        @error('offer')<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-xl font-bold text-gray-900">{{ __('price_offer.kinds.'.$offer->kind) }} <span class="font-mono text-emerald-800">{{ $offer->number }}</span></h1>
                @include('price_offers::partials.state')
            </div>
            <p class="mb-2 mt-1 text-sm text-gray-600">{{ $offer->business?->name }}@if ($offer->isOpen()) · {{ __('price_offer.answer_until', ['time' => $time]) }}@endif</p>
            @include('price_offers::partials.lines')
            @if ($paper)<p class="mt-3 text-sm"><a href="{{ $paper }}" target="_blank" rel="noopener" class="font-medium text-emerald-700 hover:underline">{{ __('price_offer.see_paper') }}</a></p>@endif

            @if ($canBuy)
                <form method="POST" action="{{ route('account.offers.buy', $offer->number) }}" class="mt-5 rounded-xl bg-emerald-50 p-4">
                    @csrf
                    <p class="text-sm text-emerald-900">{{ __('price_offer.buy_until', ['time' => $time]) }}</p>
                    <button type="submit" class="btn-primary mt-3 h-11">{{ __('price_offer.buy') }}</button>
                </form>
            @endif

            @if ($mine)
                <form method="POST" action="{{ route('account.offers.accept', $offer->number) }}" class="mt-5 space-y-3 border-t border-gray-100 pt-5" novalidate>
                    @csrf
                    @php $given = $offer->lines->where('can_give', true); @endphp
                    @foreach ($given as $line)
                        @if ($given->count() === 1)<input type="hidden" name="pick[]" value="{{ $line->id }}">
                        @else<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="pick[]" value="{{ $line->id }}" checked class="h-4 w-4 rounded border-gray-300 text-emerald-600"> {{ $line->name }}, {{ $line->qtyText() }}</label>@endif
                    @endforeach
                    @error('pick')<p class="error">{{ $message }}</p>@enderror
                    <button type="submit" class="btn-primary h-11">{{ __('price_offer.accept') }}</button>
                </form>
                @if ($left > 0)
                    <details class="mt-4" @if ($errors->has('lines.*') || $errors->has('note')) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-gray-700">{{ __('price_offer.counter', ['count' => Display::number($left)]) }}</summary>
                        <form method="POST" action="{{ route('account.offers.counter', $offer->number) }}" class="mt-3 space-y-3" novalidate>
                            @csrf
                            @include('price_offers::partials.figures', ['side' => 'buyer'])
                            <x-form.textarea name="note" :label="__('price_offer.fields.note')" maxlength="500" />
                            <button type="submit" class="btn-secondary h-11">{{ __('price_offer.send') }}</button>
                        </form>
                    </details>
                @else
                    <p class="mt-4 text-sm text-gray-600">{{ __('price_offer.last_round') }}</p>
                @endif
            @endif
            @if ($offer->isOpen())
                <form method="POST" action="{{ route('account.offers.withdraw', $offer->number) }}" class="mt-4">@csrf<button type="submit" class="btn-link !px-0 text-sm">{{ __('price_offer.withdraw') }}</button></form>
            @endif
        </section>
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            @include('price_offers::partials.steps', ['viewer' => 'buyer'])
        </section>
    </div>
</x-layouts.shop>
