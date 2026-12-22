{{-- M16.05 The state of an offer as a small label. Needs $offer. Added by hand (batch 17). --}}
<span @class(['whitespace-nowrap rounded-full px-2 py-0.5 text-xs', 'bg-sky-50 text-sky-800' => $offer->isOpen(), 'bg-emerald-50 text-emerald-700' => $offer->isLive(), 'bg-gray-100 text-gray-700' => ! $offer->isOpen() && ! $offer->isLive()])>{{ $offer->stateLabel() }}</span>
