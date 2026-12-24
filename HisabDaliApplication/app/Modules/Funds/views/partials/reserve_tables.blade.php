{{-- M50.04 The reserve fund by year and by work, for the page and for paper. Needs $years, $works, $open (links), $table (class). Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k) => __('funds.reserve.'.$k); $now = now('Asia/Dhaka')->year; @endphp
<h2 class="mb-1 mt-4 font-semibold">{{ $w('years') }}</h2>
<table class="{{ $table }}"><thead><tr><th class="px-3 py-2 text-left">{{ $w('year') }}</th><th class="num px-3 py-2 text-right">{{ __('funds.came') }}</th><th class="num px-3 py-2 text-right">{{ __('funds.went') }}</th><th class="num px-3 py-2 text-right">{{ $w('end') }}</th></tr></thead>
    <tbody>@forelse ($years as $y)<tr><td class="px-3 py-2">{{ Display::digits((string) $y['year']) }}</td><td class="num px-3 py-2 text-right tabular-nums">{{ Money::signed($y['in']) }}</td><td class="num px-3 py-2 text-right tabular-nums">{{ Money::signed($y['out']) }}</td><td class="num px-3 py-2 text-right font-medium tabular-nums">{{ Money::signed($y['end']) }}@if ($y['year'] === $now) ({{ $w('end_now') }})@endif</td></tr>
    @empty<tr><td colspan="4" class="px-3 py-2">{{ __('funds.none_between') }}</td></tr>@endforelse</tbody></table>
<h2 class="mb-1 mt-4 font-semibold">{{ $w('works') }}</h2>
<table class="{{ $table }}"><tbody>@forelse ($works as $r)<tr><td class="px-3 py-2">@if ($r['id'] === null){{ $w('other') }}@elseif ($open)<a href="{{ route('panel.building_works.show', $r['id']) }}" class="text-emerald-800 underline">{{ $r['name'] }}</a> ({{ $r['state'] }})@else{{ $r['name'] }} ({{ $r['state'] }})@endif</td><td class="num px-3 py-2 text-right tabular-nums">{{ Money::signed($r['paisa']) }}</td></tr>
    @empty<tr><td class="px-3 py-2">{{ $w('no_works') }}</td></tr>@endforelse</tbody></table>
@if ($works !== [])<p class="help muted mt-1">{{ $w('works_note') }}</p>@endif
