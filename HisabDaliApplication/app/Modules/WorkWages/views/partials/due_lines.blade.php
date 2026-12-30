{{-- M70.03, M71.03, M72.03 Work and days with their worth, as they will be reckoned. Needs $lines (Reckon::plan), $most. Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach (array_slice($lines, 0, $most) as $l) @php $e = $l['entry']; @endphp
        <li class="flex justify-between gap-3 py-1.5"><span class="min-w-0"><span class="font-medium">{{ $e->label() }}</span> <span class="tabular-nums">{{ $e->howMuch() }}</span> <span class="text-gray-500">· {{ Display::date($e->day) }}</span></span>
            <span class="shrink-0 tabular-nums">@if ($l['paisa'] === null)<span class="text-amber-900">{{ __('work_wages.'.($e->kind === 'job' ? 'no_sum' : 'no_rate')) }}</span>@elseif ($e->kind === 'piece' && $l['paisa'] === 0)<span class="text-gray-500">{{ __('work_wages.by_day') }}</span>@else{{ Money::signed($l['paisa']) }}@endif</span></li>
    @endforeach
</ul>
@if (count($lines) > $most)<p class="help">{{ __('work_wages.more', ['n' => Display::number(count($lines) - $most)]) }}</p>@endif
