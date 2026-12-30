{{-- M80.18 One disagreement in words: who said what, what was offered, what was decided. Needs $t (SafeDealTrouble), $deal, $photoRoute; $names = false for the two themselves. Added by hand (batch 48). --}}
@php
    use App\Modules\AdChats\Support\AdOffers; use App\Modules\SafeDeals\Models\SafeDeal; use App\Modules\SafeDeals\Models\SafeDealTrouble; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('safe_deals.trouble.'.$k, $v); $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
    $side = fn (string $s) => __('safe_deals.sides.'.$s); $back = fn (int $p, bool $goods) => $p === 0 ? $w('none_back') : $w($goods ? 'back_goods' : 'back', ['amount' => AdOffers::taka($p)]);
@endphp
<div class="space-y-2">
    <p class="font-medium">{{ $side($t->side) }}: {{ __('safe_deals.reasons.'.$t->reason) }} <span class="font-normal text-gray-500">{{ $time($t->created_at) }}</span></p>
    @if (filled($t->words))<p class="whitespace-pre-line break-words text-gray-800">{{ $t->words }}</p>@endif
    @include('safe_deals::partials.photos', ['photos' => $t->photos->where('side', $t->side), 'route' => $photoRoute, 'number' => $deal->number])
    @if ($t->other_at)
        <p class="font-medium">{{ $side($t->side === 'buyer' ? 'seller' : 'buyer') }} <span class="font-normal text-gray-500">{{ $time($t->other_at) }}</span></p>
        @if (filled($t->other_words))<p class="whitespace-pre-line break-words text-gray-800">{{ $t->other_words }}</p>@endif
        @include('safe_deals::partials.photos', ['photos' => $t->photos->where('side', '!=', $t->side), 'route' => $photoRoute, 'number' => $deal->number])
    @endif
    @if ($t->offer_side && $t->state === SafeDealTrouble::OPEN)<p class="rounded-lg bg-white px-3 py-2 ring-1 ring-inset ring-gray-200">{{ $w('offered', ['who' => $side($t->offer_side), 'what' => $back($t->offer_paisa, $t->offer_goods)]) }}</p>@endif
    @if ($t->settled_by === 'agreed')<p class="font-medium">{{ $w('agreed', ['what' => $back($t->back_paisa, $t->goods_back)]) }}</p>@endif
    @if ($t->decided_at)
        <div class="rounded-lg bg-white px-3 py-2 ring-1 ring-inset ring-gray-200">
            <p class="font-medium">{{ $t->settled_by === 'appeal' ? $w('first_decision') : $w('decision', ['what' => $back($t->back_paisa, $t->goods_back)]) }} <span class="font-normal text-gray-500">{{ $time($t->decided_at) }}</span></p>
            <p class="whitespace-pre-line break-words text-gray-800">{{ $t->decision_words }}</p>
            @if ($t->state === SafeDealTrouble::DECIDED)<p class="text-gray-600">{{ $w('until', ['time' => $time($t->appeal_until)]) }}</p>@endif
        </div>
    @endif
    @if ($t->appealed_at)<p class="font-medium">{{ $w('appealed', ['who' => $side($t->appeal_side)]) }}</p>@if (filled($t->appeal_words))<p class="whitespace-pre-line break-words text-gray-800">{{ $t->appeal_words }}</p>@endif @endif
    @if ($t->settled_by === 'appeal')
        <div class="rounded-lg bg-white px-3 py-2 ring-1 ring-inset ring-gray-200"><p class="font-medium">{{ $w('last', ['what' => $back($t->back_paisa, $t->goods_back)]) }}</p><p class="whitespace-pre-line break-words text-gray-800">{{ $t->final_words }}</p></div>
    @endif
</div>
