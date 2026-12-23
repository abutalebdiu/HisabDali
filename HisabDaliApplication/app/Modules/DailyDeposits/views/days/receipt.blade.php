{{--
    M38.02 Receipt for the driver: number, day, vehicle, amount, what is still
    owed. 80 mm, half a sheet (A5) or A4, on the business's own print sheet
    (print_templates::layouts.sheet, doc type "receipt"), in its language.
    Needs $layout, $title, $docNumber, $docDate, $deposit, $label, $after,
    $paper, $papers. Added by hand (batch 21).
--}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $r = fn (string $key, array $replace = []) => __('daily_deposits.receipt.'.$key, $replace, $lang);
    $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $written = $deposit->created_at->copy()->timezone('Asia/Dhaka');
@endphp

@section('tools')
    @foreach ($papers as $p)
        @if ($p !== $paper)<a class="alt" href="{{ route('panel.daily_deposits.receipt', [$deposit, 'paper' => $p]) }}">{{ __('daily_deposits.papers.'.$p) }}</a>@endif
    @endforeach
    <a class="alt" href="{{ route('panel.daily_deposits.index', ['day' => $deposit->day->toDateString()]) }}">{{ __('daily_deposits.title') }}</a>
@endsection

@section('stamp')
    @if (! $deposit->counts())<div class="stamp">{{ $r('reversed') }}</div>@endif
@endsection

@section('body')
    <table>
        <tr><td>{{ $r('driver') }}</td><td class="num">{{ $deposit->party?->name }}</td></tr>
        @if ($label !== '')<tr><td>{{ $r('vehicle') }}</td><td class="num" style="white-space:normal">{{ $label }}@if ($deposit->dailyDay && $deposit->dailyDay->shift !== 'full') ({{ __('daily_deposits.shifts.'.$deposit->dailyDay->shift, [], $lang) }})@endif</td></tr>@endif
        <tr class="totals big"><td>{{ $r('amount') }}</td><td class="num">{{ $money($deposit->amount_paisa) }}</td></tr>
        <tr><td>{{ $r('account') }}</td><td class="num" style="white-space:normal">{{ $lang === 'en' ? $deposit->account?->name_en : $deposit->account?->name_bn }}</td></tr>
        <tr class="totals"><td>{{ $r($after < 0 ? 'ahead' : 'owed') }}</td><td class="num">{{ $money(abs($after)) }}</td></tr>
    </table>
    <p class="muted" style="margin-top:6px">{{ $r('written', ['name' => $deposit->creator?->name ?? '—', 'at' => PrintLayout::num($layout, $written->format('d/m/Y H:i'))]) }}</p>
    @if ($deposit->late_days > 0)<p class="muted">{{ __('daily_backdated.mark', ['days' => PrintLayout::num($layout, (string) $deposit->late_days)], $lang) }}</p>@endif
@endsection
