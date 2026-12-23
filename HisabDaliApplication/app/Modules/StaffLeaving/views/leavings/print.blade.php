{{-- M79.11 The settlement on paper (A4) with places to sign. Needs $leaving, $layout, $paid, $things, $confirmed, $lang. Added by hand (batch 26). --}}
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords; use App\Modules\StaffLeaving\Support\Say;
    $p = fn (string $key) => __('staff_leaving.paper.'.$key);
    $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
    $date = fn ($day) => PrintLayout::date($layout, $day);
    $title = $p('title'); $docNumber = (string) $leaving->number; $docDate = $leaving->entry_date?->format('d/m/Y') ?? '';
    $lines = $leaving->lines->where('included', true)->where('side', '<>', 'advance');
    $short = $leaving->short_paisa;
@endphp
@extends('print_templates::layouts.sheet')
@section('tools')<a class="alt" href="{{ route('panel.staff_leaving.print', [$leaving, 'lang' => $lang === 'bn' ? 'en' : 'bn']) }}">{{ $p('other_lang') }}</a><a class="alt" href="{{ route('panel.staff_leaving.show', $leaving) }}">{{ $p('back') }}</a>@endsection
@section('stamp')@if ($leaving->isOpen())<div class="stamp">{{ $p('draft') }}</div>@elseif (! $leaving->isApproved())<div class="stamp">{{ $p('reversed') }}</div>@endif @endsection
@section('body')
    <table class="grid">
        <tr><th>{{ $p('name') }}</th><td>{{ $leaving->getAttribute('name') }}</td><th>{{ $p('number') }}</th><td>{{ PrintLayout::num($layout, $leaving->employee->number) }}</td></tr>
        <tr><th>{{ $p('post') }}</th><td>{{ $leaving->post ?? '—' }}</td><th>{{ $p('why') }}</th><td>{{ $leaving->whyLabel() }}</td></tr>
        <tr><th>{{ $p('from') }}</th><td>{{ $date($leaving->service_from) }}</td><th>{{ $p('to') }}</th><td>{{ $date($leaving->last_day) }}</td></tr>
        <tr><th>{{ $p('service') }}</th><td colspan="3">{{ Say::service($leaving->facts['service'] ?? ['years' => 0, 'months' => 0, 'days' => 0]) }}</td></tr>
    </table>
    <table class="grid">
        <thead><tr><th>{{ $p('what') }}</th><th class="num">{{ $p('taka') }}</th></tr></thead>
        <tbody>
            @foreach ($lines as $line)
                <tr><td>{{ Say::name($line) }}@foreach (Say::how($line) as $part)<br><small class="muted">{{ $part }}</small>@endforeach @if ($line->by_hand && $line->reason)<br><small class="muted">{{ $line->reason }}</small>@endif</td><td class="num">{{ $line->side === 'cut' ? '−' : '' }}{{ $money($line->amount_paisa) }}</td></tr>
            @endforeach
            @if ($leaving->advance_paisa > 0)<tr><td>{{ __('staff_leaving.show.advance') }}</td><td class="num">−{{ $money($leaving->advance_paisa) }}</td></tr>@endif
            <tr class="big"><td>{{ $short > 0 ? $p('owes_words') : __('staff_leaving.show.net') }}</td><td class="num">{{ $money($short > 0 ? $short : $leaving->net_paisa) }}</td></tr>
            @if ($paid > 0)<tr><td>{{ $p('paid') }}</td><td class="num">{{ $money($paid) }}</td></tr>@endif
        </tbody>
    </table>
    <p>{{ $p('words') }}: <strong>{{ MoneyWords::of($short > 0 ? $short : $leaving->net_paisa, $lang) }}</strong></p>
    @if ($things->isNotEmpty() && ! $leaving->reversed_at)<p>{{ $p('things') }}: {{ $things->map(fn ($thing) => $thing->asset->label())->join(', ') }}</p>@endif
    @unless ($confirmed)<p class="muted"><small>{{ $p('not_confirmed') }}</small></p>@endunless
    <p style="margin-top:24px">{{ $p('received') }}</p>
    <div class="signatures"><div>{{ $p('sign_employee') }}</div><div>{{ $p('sign_witness') }}</div></div>
    <div class="signatures"><div>{{ $p('sign_maker') }}</div><div>{{ $p('sign_owner') }}</div></div>
@endsection
