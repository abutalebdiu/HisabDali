{{-- M62.04 Pieces with garment and rate, as they will be or were reckoned. Needs $lines, $link (may a piece be divided?), $most. Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach (array_slice($lines, 0, $most) as $l)
        <li class="flex justify-between gap-3 py-1.5"><span class="min-w-0"><span class="font-medium tabular-nums">{{ Display::digits($l['tag']) }}</span> {{ $l['garment']?->label() ?? __('tailor_wages.gone') }}@if ($l['part'] !== 'whole') ({{ __('tailor_wage_rates.options.part.'.$l['part']) }})@endif @if ($l['urgent'])<span class="text-rose-700">· {{ __('tailor_orders.urgent') }}</span>@endif <span class="text-gray-500">· {{ Display::date(\Illuminate\Support\Carbon::parse($l['done_on'])) }}</span>@if ($link) · <a href="{{ route('panel.tailor_wages.piece', $l['piece_id']) }}" class="underline decoration-gray-300">{{ __('tailor_wages.buttons.divide') }}</a>@endif</span>
            <span class="shrink-0 tabular-nums">@if ($l['paisa'] === null)<span class="text-amber-900">{{ __('tailor_wages.no_rate') }}</span>@else{{ Money::show($l['paisa']) }}@endif</span></li>
    @endforeach
</ul>
@if (count($lines) > $most)<p class="help">{{ __('tailor_wages.more', ['n' => Display::number(count($lines) - $most)]) }}</p>@endif
