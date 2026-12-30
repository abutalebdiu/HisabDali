{{-- M69.04 The one paper for the guest: every line by day, what was paid when, what is left, the numbers of the common bills. No mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $stay, $facts, $bill (StayPaper::of), $rules. Added by hand (batch 41). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use Carbon\CarbonImmutable;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('hotel_bills.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v); $day = fn (string $d) => $n(CarbonImmutable::parse($d)->format('d-m-Y'));
    $what = fn (array $r) => $r['room'] !== null ? $t('paper.night', ['room' => PrintLayout::code($layout, $r['room'])]) : $r['words'].((float) $r['qty'] == 1.0 ? '' : ' · '.$n(rtrim(rtrim(number_format((float) $r['qty'], 3, '.', ''), '0'), '.')).' × '.$cash($r['rate']));
    $off = $stay->isOff(); $open = collect($bill['lines'])->contains('open', true);
    $text = [$layout['business_name'], $t('paper.title').' '.$docNumber, $t('paper.guest').': '.$stay->guest(), $t('paper.rooms').': '.$facts['rooms'], $facts['days'], ...array_map(fn ($r) => $day($r['day']).' '.$what($r).': '.$cash($r['paisa']), $bill['lines'])];
    $bill['discount'] > 0 && $text[] = $t('paper.discount').': - '.$cash($bill['discount']); $bill['returned'] > 0 && $text[] = $t('paper.returned').': - '.$cash($bill['returned']); $bill['vat_top'] > 0 && $text[] = $t('paper.vat_top').': '.$cash($bill['vat_top']);
    $text = implode("\n", [...$text, $t('paper.total').': '.$cash($bill['total']), $t('paper.paid').': '.$cash($bill['paid']), $bill['over'] > 0 ? $t('paper.over').': '.$cash($bill['over']) : $t('paper.due').': '.$cash($bill['due'])]);
@endphp
@section('tools')
    @foreach (['a4', 'a5', 'thermal80'] as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.hotel_bills.paper', ['hotelStay' => $stay, 'paper' => $p]) }}">{{ __('hotel_bills.paper.papers.'.$p) }}</a>@endif @endforeach
    @if (\App\Support\Access\Access::allows('service.hotel.booking.view'))<a class="alt" href="{{ route('panel.hotel_stays.show', $stay) }}">{{ __('hotel_bills.paper.back_link') }}</a>@endif
    <details style="max-width:148mm;margin:8px auto;text-align:left"><summary>{{ __('hotel_bills.paper.copy') }}</summary><textarea id="words" rows="10" readonly style="width:100%;margin-top:6px">{{ $text }}</textarea><button type="button" id="copy" hidden data-done="{{ __('hotel_bills.paper.copied') }}">{{ __('hotel_bills.paper.copy_button') }}</button>
        <script>(() => { const b = document.getElementById('copy'), w = document.getElementById('words'); if (! navigator.clipboard) return; b.hidden = false; b.addEventListener('click', () => navigator.clipboard.writeText(w.value).then(() => { b.textContent = b.dataset.done; }).catch(() => w.select())); })();</script></details>
@endsection
@section('stamp')@if ($off)<div class="stamp">{{ $facts['state'] }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0">{{ $t('paper.guest') }}: <strong>{{ $stay->guest() }}</strong></p>
    <p style="margin:2px 0">{{ $t('paper.rooms') }}: {{ $facts['rooms'] }} · {{ $facts['people'] }}</p>
    <p style="margin:2px 0">{{ $facts['days'] }}@if ($open) <span class="muted">({{ $t('paper.so_far') }})</span>@endif</p>
    @if ($bill['lines'] === [])<p class="muted">{{ $t('paper.none') }}</p>
    @else<table><thead><tr><th>{{ $t('paper.day') }}</th><th>{{ $t('paper.what') }}</th><th class="num">{{ $t('paper.sum') }}</th></tr></thead><tbody>@foreach ($bill['lines'] as $r)<tr><td style="white-space:nowrap">{{ $day($r['day']) }}</td><td>{{ $what($r) }}@if ($r['open']) <span class="muted">({{ $t('paper.open') }})</span>@endif</td><td class="num">{{ $cash($r['paisa']) }}</td></tr>@endforeach</tbody></table>@endif
    <table>
        @if ($bill['discount'] > 0 || $bill['returned'] > 0 || $bill['vat_top'] > 0)<tr class="totals"><td>{{ $t('paper.sub') }}</td><td class="num">{{ $cash($bill['sum']) }}</td></tr>@endif
        @if ($bill['discount'] > 0)<tr><td>{{ $t('paper.discount') }}</td><td class="num">- {{ $cash($bill['discount']) }}</td></tr>@endif
        @if ($bill['returned'] > 0)<tr><td>{{ $t('paper.returned') }}</td><td class="num">- {{ $cash($bill['returned']) }}</td></tr>@endif
        @if ($bill['vat_top'] > 0)<tr><td>{{ $t('paper.vat_top') }}</td><td class="num">{{ $cash($bill['vat_top']) }}</td></tr>@endif
        <tr class="big"><td>{{ $t('paper.total') }}</td><td class="num">{{ $cash($bill['total']) }}</td></tr>
        @if ($bill['vat_top'] <= 0 && $bill['vat'] > 0)<tr><td class="muted">{{ $t('paper.vat_in') }}</td><td class="num muted">{{ $cash($bill['vat']) }}</td></tr>@endif
    </table>
    @if ($bill['money'] !== [])<p style="margin:8px 0 2px;font-weight:700">{{ $t('paper.money') }}</p><table><tbody>@foreach ($bill['money'] as $m)<tr><td style="white-space:nowrap">{{ $day($m['day']) }}</td><td>{{ $t('kinds.'.$m['what']) }} <span class="muted">{{ $n($m['number']) }}</span></td><td class="num">{{ $m['paisa'] < 0 ? '- ' : '' }}{{ $cash(abs($m['paisa'])) }}</td></tr>@endforeach
        @if ($bill['kept'] > 0)<tr><td></td><td>{{ $t('paper.kept') }}</td><td class="num">- {{ $cash($bill['kept']) }}</td></tr>@endif
        @if ($bill['other'] !== 0)<tr><td></td><td>{{ $t('paper.other') }}</td><td class="num">{{ $bill['other'] < 0 ? '- ' : '' }}{{ $cash(abs($bill['other'])) }}</td></tr>@endif</tbody></table>@endif
    <table><tr><td>{{ $t('paper.paid') }}</td><td class="num">{{ $cash($bill['paid']) }}</td></tr><tr class="big"><td>{{ $t($bill['over'] > 0 ? 'paper.over' : 'paper.due') }}</td><td class="num">{{ $cash($bill['over'] > 0 ? $bill['over'] : $bill['due']) }}</td></tr></table>
    @if ($bill['numbers'] !== [])<p class="muted" style="font-size:.85em">{{ $t('paper.numbers') }}: {{ implode(', ', array_map($n, $bill['numbers'])) }}</p>@endif
    @if ($rules !== [])<p style="margin:8px 0 2px;font-weight:700">{{ $t('paper.rules') }}</p><ul style="margin:0;padding-left:18px">@foreach ($rules as $rule)<li>{{ $rule }}</li>@endforeach</ul>@endif
@endsection
