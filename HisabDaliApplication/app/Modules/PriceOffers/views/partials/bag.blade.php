{{-- M16.05 Under a line of the bag or the checkout: the price is the agreed one, or there is one for another quantity. Needs $line. Added by hand (batch 17). --}}
@php use App\Support\Display; @endphp
@if ($line['deal'] ?? null)
    <p class="mt-1 text-xs font-medium text-emerald-700">{{ __('price_offer.bag.agreed', ['number' => $line['deal']['number'], 'time' => Display::digits($line['deal']['until']->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'))]) }}</p>
@elseif ($line['deal_other'] ?? null)
    <p class="mt-1 text-xs text-amber-800">{{ __('price_offer.bag.other', ['qty' => $line['deal_other']['qty_text'], 'price' => App\Modules\Ledger\Support\Money::show($line['deal_other']['rate_paisa'])]) }}</p>
@endif
