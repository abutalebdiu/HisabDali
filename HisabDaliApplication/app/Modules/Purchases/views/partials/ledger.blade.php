{{-- M11 The ledger entry of a purchase, return or payment (Dr/Cr per account). Written by hand (batch 4). --}}
@php use App\Support\Display; use App\Modules\Stock\Support\Num; @endphp
<section class="card text-sm">
    <h2 class="font-semibold mb-2">{{ __('purchases.ledger') }}</h2>
    @if (! $journal)
        <p class="text-gray-500">{{ __('purchases.no_ledger') }}</p>
    @else
        <ul class="space-y-1">
            @foreach ($journal->lines as $l)
                <li class="flex justify-between gap-2">
                    <span class="truncate">{{ $l->account?->code }} {{ $l->account?->label() }}</span>
                    <span class="shrink-0">{{ $l->debit > 0 ? Display::money(Num::taka((int) $l->debit)).' '.__('purchases.dr') : Display::money(Num::taka((int) $l->credit)).' '.__('purchases.cr') }}</span>
                </li>
            @endforeach
        </ul>
        <p class="text-xs text-gray-500 mt-2">{{ Display::date($journal->entry_date) }}</p>
    @endif
</section>
