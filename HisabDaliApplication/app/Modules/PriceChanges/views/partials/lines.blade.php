{{-- M64.04 Goods with their prices before and after. Needs $lines, $costs; $by: item (the name of the good leads) or change (day and company lead). Added by hand (batch 39). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\PriceChanges\Support\ChangeBook; use App\Support\Display; $show = fn (?int $n) => $n === null ? '—' : Money::show($n); @endphp
<div class="card overflow-x-auto !p-0"><table class="table"><thead><tr><th>{{ __($by === 'item' ? 'price_changes.columns.item' : 'price_changes.columns.day') }}</th>@if ($costs)<th class="text-right">{{ __('price_changes.columns.buy') }}</th>@endif<th class="text-right">{{ __('price_changes.columns.sell') }}</th></tr></thead><tbody>
    @foreach ($lines as $l)
        <tr>
            <td>@if ($by === 'item')<a href="{{ route('panel.price_changes.good', $l->item_id) }}" class="font-medium underline decoration-gray-300">{{ $l->item?->name }}</a>@else<a href="{{ route('panel.price_changes.show', $l->price_change_id) }}" class="font-medium underline decoration-gray-300">{{ Display::date($l->change->holds_from) }}</a><span class="block text-xs text-gray-600">{{ $l->change->company() }}@if ($by === 'both') · {{ $l->item?->name }}@endif</span>@endif
                <span class="block text-xs text-gray-600">{{ __('price_changes.form.per', ['unit' => $l->unitWord()]) }}</span>
                @if ($l->skipped)<span class="block text-xs text-amber-800">{{ __('price_changes.skipped') }}</span>@elseif ($l->heldBack('sell'))<span class="block text-xs text-amber-800">{{ __('price_changes.held_sell') }}</span>@elseif ($costs && $l->heldBack('buy'))<span class="block text-xs text-amber-800">{{ __('price_changes.held_buy') }}</span>@endif @if ($l->kept)<span class="block text-xs text-amber-800">{{ __('price_changes.kept') }}</span>@endif</td>
            @foreach (array_filter([$costs ? 'buy' : null, 'sell']) as $of)
                @php [$was, $now] = [$l->{'old_'.$of.'_paisa'}, $l->{'new_'.$of.'_paisa'}]; @endphp
                <td class="text-right">@if ($now === null)<span class="text-gray-600">{{ __('price_changes.same') }}</span>@else<span class="font-medium">{{ $show($now) }}</span><span class="block text-xs text-gray-600">{{ __('price_changes.was', ['sum' => $show($was)]) }}@if ($was) ({{ ChangeBook::percent($was, $now) }})@endif</span>@endif</td>
            @endforeach
        </tr>
    @endforeach
</tbody></table></div>
