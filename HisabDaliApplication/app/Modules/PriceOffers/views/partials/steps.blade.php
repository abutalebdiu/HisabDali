{{-- M16.05 What both sides said, oldest first, with the figures of each step. Needs $offer, $steps, $viewer (buyer or seller). Added by hand (batch 17). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $names = $offer->lines->keyBy('line_no'); @endphp
<ol class="space-y-3 text-sm">
    @foreach ($steps as $step)
        <li @class(['rounded-xl px-4 py-3', 'bg-emerald-50' => $step->side === $viewer, 'bg-gray-50' => $step->side !== $viewer])>
            <p class="flex flex-wrap justify-between gap-2">
                <span><span class="font-medium text-gray-900">{{ $step->side === $viewer ? __('price_offer.you') : __('price_offer.sides.'.$step->side) }}</span> <span class="text-gray-600">{{ __('price_offer.actions.'.$step->action) }}</span></span>
                <span class="text-xs text-gray-500">{{ Display::digits($step->created_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</span>
            </p>
            @if ($step->figures)
                <ul class="mt-1 text-gray-700">
                    @foreach ($step->figures as $figure)
                        @php $line = $names->get($figure['line_no']); @endphp
                        <li>{{ $line?->name }}@if ($figure['qty'] !== null): {{ Display::quantity($figure['qty']) }} {{ $line?->unit_label }}@endif @if ($figure['rate_paisa'] !== null) × {{ Money::show((int) $figure['rate_paisa']) }}@endif</li>
                    @endforeach
                </ul>
            @endif
            @if (filled($step->note))<p class="mt-1 whitespace-pre-line break-words text-gray-900">{{ $step->note }}</p>@endif
        </li>
    @endforeach
</ol>
