{{-- M16.05 One offer for the seller. Needs $offer, $steps, $facts, $products, $mayTake (every line has the buyer's price), $mayPaper. Added by hand (batch 17). --}}
@php use App\Support\Access\Access; use App\Support\Display; $time = Display::digits($offer->valid_until->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); @endphp
<x-layouts.panel :title="$offer->number">
    <a href="{{ route('panel.price_offers.index') }}" class="btn-link !px-0">← {{ __('price_offer.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl"><span class="font-mono">{{ $offer->number }}</span> @include('price_offers::partials.state')</h1>
    @error('offer')<p class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
    @error('quotation')<p class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <p class="mb-2 text-sm text-gray-600">{{ $offer->person_name }}@if ($offer->areaLabel() !== ''), {{ $offer->areaLabel() }}@endif · {{ __($offer->isOpen() ? 'price_offer.answer_until' : ($offer->isLive() ? 'price_offer.buyer_until' : 'price_offer.was_until'), ['time' => $time]) }}</p>
                @include('price_offers::partials.lines')
                @if ($offer->quotation && Access::allows('core.sales.quotation.view'))<p class="mt-3 text-sm">{{ __('price_offer.panel.paper') }}: <a href="{{ route('panel.quotations.show', $offer->quotation) }}" class="btn-link !px-0 font-mono">{{ $offer->quotation->number }}</a></p>@endif
            </section>
            @if ($offer->waitsOn('seller'))
                @allowed('commerce.seller.offer.update')
                @if ($mayTake)
                    <section class="card"><form method="POST" action="{{ route('panel.price_offers.take', $offer->number) }}">@csrf<p class="mb-3 text-sm text-gray-600">{{ __('price_offer.panel.take_help') }}</p><button type="submit" class="btn-primary">{{ __('price_offer.panel.take') }}</button></form></section>
                @endif
                <form method="POST" action="{{ route('panel.price_offers.answer', $offer->number) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('price_offer.panel.answer') }}</h2>
                    @include('price_offers::partials.figures', ['side' => 'seller'])
                    <x-form.textarea name="note" :label="__('price_offer.fields.note')" maxlength="500" />
                    @if ($mayPaper)<x-form.checkbox name="quotation" :label="__('price_offer.panel.make_paper')" :help="__('price_offer.panel.make_paper_help')" />@endif
                    <button type="submit" class="btn-primary">{{ __('price_offer.send') }}</button>
                </form>
                <details class="card" @if ($errors->has('why')) open @endif>
                    <summary class="cursor-pointer text-sm font-medium">{{ __('price_offer.panel.refuse') }}</summary>
                    <form method="POST" action="{{ route('panel.price_offers.refuse', $offer->number) }}" class="mt-3 space-y-3" novalidate>
                        @csrf
                        <x-form.textarea name="why" :label="__('price_offer.fields.why')" maxlength="500" required />
                        <button type="submit" class="btn-danger">{{ __('price_offer.panel.refuse') }}</button>
                    </form>
                </details>
                @endallowed
            @endif
        </div>
        <aside><section class="card">@include('price_offers::partials.steps', ['viewer' => 'seller'])</section></aside>
    </div>
</x-layouts.panel>
