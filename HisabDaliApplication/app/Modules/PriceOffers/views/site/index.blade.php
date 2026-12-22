{{-- M16.05 "আমার দরদাম" (/account/offers). Needs $offers. Added by hand (batch 17). --}}
@php use App\Support\Display; @endphp
<x-layouts.site :title="__('price_offer.mine')">
    @include('site.partials.page-head', ['heading' => __('price_offer.mine'), 'intro' => __('price_offer.buyer_intro'), 'parent' => [__('account.menu'), route('account.home')]])
    <section class="mx-auto max-w-4xl space-y-6 px-4 py-8">
        @if ($offers->isEmpty())
            <p class="rounded-2xl border border-gray-200 bg-white p-6 text-gray-600 shadow-sm">{{ __('price_offer.buyer_empty') }}</p>
        @else
            <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white px-5 shadow-sm">
                @foreach ($offers as $offer)
                    <li class="flex flex-wrap items-center gap-2 py-4 text-sm">
                        <span class="min-w-0 flex-1"><a href="{{ route('account.offers.show', $offer->number) }}" class="font-medium text-emerald-800 hover:underline">{{ $offer->title() }}</a>
                            <span class="block text-gray-600"><span class="font-mono">{{ $offer->number }}</span> · {{ $offer->business?->name }} · {{ Display::date($offer->opened_at->copy()->timezone('Asia/Dhaka')) }}</span></span>
                        @include('price_offers::partials.state')
                    </li>
                @endforeach
            </ul>
            {{ $offers->links() }}
        @endif
    </section>
</x-layouts.site>
