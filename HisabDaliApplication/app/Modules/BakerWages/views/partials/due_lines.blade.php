{{-- M67.05 Batches and days with what they earn, as they will be reckoned. Needs $lines, $link (may a batch be shared?), $most. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach (array_slice($lines, 0, $most) as $l) @php $day = Display::date(\Illuminate\Support\Carbon::parse($l['done_on'])); @endphp
        <li class="flex justify-between gap-3 py-1.5"><span class="min-w-0">@if ($l['kind'] === 'day')<span class="font-medium">{{ __('baker_wages.day_worked') }}</span> <span class="text-gray-500">· {{ $day }}</span>@else<span class="font-medium">{{ $l['item']?->name ?? __('baker_wages.gone') }}</span> <span class="tabular-nums">{{ Display::quantity($l['qty']) }} {{ $l['item']?->unitSymbol() }}</span>@if ($l['shares'] > 1 && $l['share'] !== $l['shares']) <span class="text-gray-600">({{ __('baker_wages.share_of', ['share' => Display::number($l['share']), 'shares' => Display::number($l['shares'])]) }})</span>@endif <span class="text-gray-500">· {{ $day }}</span>@if ($link) · <a href="{{ route('panel.baker_wages.batch', $l['batch_id']) }}" class="underline decoration-gray-300">{{ __('baker_wages.buttons.divide') }}</a>@endif @endif</span>
            <span class="shrink-0 tabular-nums">@if ($l['paisa'] === null)<span class="text-amber-900">{{ __('baker_wages.no_rate') }}</span>@elseif ($l['kind'] === 'batch' && $l['basis'] === 'day')<span class="text-gray-500">{{ __('baker_wages.by_day') }}</span>@else{{ Money::show($l['paisa']) }}@endif</span></li>
    @endforeach
</ul>
@if (count($lines) > $most)<p class="help">{{ __('baker_wages.more', ['n' => Display::number(count($lines) - $most)]) }}</p>@endif
