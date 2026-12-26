{{-- M63.03 On the stock page of a good: so much of it lies on repair tickets. Needs $item. Added by hand (batch 38). --}}
@php $held = \App\Modules\Repairs\Support\Parts::held(\App\Support\Access\CurrentBusiness::get(), [(string) $item->getKey()])[(string) $item->getKey()] ?? 0; @endphp
@if ($held > 0)<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('repairs.work.held_line', ['qty' => \App\Support\Display::quantity(\App\Modules\Stock\Support\Num::format($held, 3)).' '.$item->unitSymbol()]) }}</p>@endif
