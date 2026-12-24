{{-- M50.05 The sums of a month, on the page and on paper. Needs $account, $table (class). Added by hand (batch 31). --}}
@php
    use App\Modules\FlatNotices\Support\MonthAccounts; use App\Modules\MosquePublic\Support\Figures; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('flat_notices.account.'.$k, $v); $f = $account->figures; $o = $account->owing; $td = 'px-3 py-2'; $n = 'num px-3 py-2 text-right tabular-nums';
@endphp
<table class="{{ $table }}"><tbody>
    <tr><td class="{{ $td }}">{{ $w('opening') }}</td><td class="{{ $n }}">{{ Figures::money($f['opening']) }}</td></tr>
    @foreach (['in', 'out'] as $side)
        <tr><td class="{{ $td }}"><strong>{{ $w($side) }}</strong></td><td class="{{ $n }}"><strong>{{ Figures::money($f[$side.'_total']) }}</strong></td></tr>
        @foreach ($f[$side] as $head)<tr><td class="px-3 py-1.5" style="padding-left:1.75rem">{{ Figures::name($head) }}</td><td class="{{ $n }}">{{ Figures::money($head['paisa']) }}</td></tr>@endforeach
    @endforeach
    <tr><td class="{{ $td }}"><strong>{{ $w('closing') }}</strong></td><td class="{{ $n }}"><strong>{{ Figures::money($f['closing']) }}</strong></td></tr>
    @if ($o['reserve'] !== null)<tr><td class="{{ $td }}">{{ $w('reserve') }}</td><td class="{{ $n }}">{{ Figures::money($o['reserve']) }}</td></tr>@endif
</tbody></table>
<p class="mt-3 text-sm" style="margin-top:8px">{{ MonthAccounts::owing($account) }}</p>
@if ($account->show_flats && $o['list'] !== [])<table class="{{ $table }} mt-2"><thead><tr><th class="px-3 py-2 text-left">{{ __('flat_notices.fields.flat') }}</th><th class="{{ $n }}">{{ $w('left') }}</th></tr></thead><tbody>@foreach ($o['list'] as [$flat, $paisa])<tr><td class="{{ $td }}">{{ Display::digits((string) $flat) }}</td><td class="{{ $n }}">{{ Figures::money((int) $paisa) }}</td></tr>@endforeach</tbody></table>@endif
@if (filled($account->words))<p class="mt-3 whitespace-pre-line text-sm" style="white-space:pre-line;margin-top:8px">{{ $account->words }}</p>@endif
