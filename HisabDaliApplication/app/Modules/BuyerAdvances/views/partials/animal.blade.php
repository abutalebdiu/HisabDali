{{-- M59.04 On the page of an animal: who booked it, or the button to take booking money. Only for who may write money. Needs only $unit. Added by hand (batch 36). --}}
@php
    use App\Modules\BuyerAdvances\Support\Advances; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('agri.livestock.money.create'); $booking = Advances::standing(\App\Support\Access\CurrentBusiness::get(), (string) $unit->getKey());
@endphp
@if ($booking && $may)
    <section class="card mb-4" aria-label="{{ __('buyer_advances.singular') }}"><p class="font-semibold">{{ __('buyer_advances.booked_by', ['who' => $booking->party->name]) }}</p>
        <p class="text-sm text-gray-600">{{ __('buyer_advances.sums.left') }}: {{ Money::show(max(0, Advances::left($booking))) }}@if ($booking->agreed_paisa) · {{ __('buyer_advances.of_price', ['sum' => Money::show($booking->agreed_paisa)]) }}@endif @if ($booking->take_on) · {{ __('buyer_advances.takes_on', ['day' => Display::date($booking->take_on)]) }}@endif</p>
        @unless ($unit->asset->isActive())<p class="text-sm text-amber-900">{{ __('buyer_advances.why.gone') }}</p>@endunless
        <a class="btn-link !px-0" href="{{ route('panel.buyer_advances.show', $booking) }}">{{ __('ui.view') }}</a></section>
@elseif ($booking)
    <p class="card mb-4 text-sm">{{ __('buyer_advances.is_booked') }}</p>
@elseif ($may && $unit->asset->isActive())
    <p class="mb-4"><a class="btn-secondary" href="{{ route('panel.buyer_advances.create', ['animal' => $unit->getKey()]) }}">{{ __('buyer_advances.new') }}</a></p>
@endif
