{{-- M69.02 The paper of a booking (A4): days, rooms, people, the rules as they stood; sums only for who sees them. No mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $stay, $lines, $see, $rules. Added by hand (batch 41). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use Carbon\CarbonImmutable;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('hotel_stays.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v); $d = fn ($day) => $n(CarbonImmutable::parse($day)->format('d-m-Y'));
@endphp
@section('tools')<a class="alt" href="{{ route('panel.hotel_stays.show', $stay) }}">{{ __('hotel_stays.sheet.back') }}</a>@endsection
@section('stamp')@if ($stay->isOff())<div class="stamp">{{ $stay->stateLabel($l) }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0">{{ $t('sheet.guest') }}: <strong>{{ $stay->guest() }}</strong></p>
    <p style="margin:2px 0">{{ $t('days', ['from' => $d($stay->arrive_on), 'to' => $d($stay->left_on ?? $stay->leave_on), 'n' => $n($stay->nightCount())]) }}</p>
    <p style="margin:2px 0">{{ $t($stay->children > 0 ? 'people_both' : 'people', ['n' => $n($stay->adults), 'c' => $n($stay->children)]) }}</p>
    @if ($stay->agent_ref)<p style="margin:2px 0">{{ $t('fields.agent_ref') }}: {{ $stay->agent_ref }}</p>@endif
    <table><thead><tr><th>{{ $t('sheet.room') }}</th><th>{{ $t('sheet.nights') }}</th>@if ($see)<th class="num">{{ $t('fields.price') }}</th><th class="num">{{ $t('sheet.sum') }}</th>@endif</tr></thead><tbody>
        @foreach ($lines as $line)<tr><td>{{ PrintLayout::code($layout, $line['room']?->number) }}@if ($line['room']?->type) <span class="muted">{{ $line['room']->type->name }}</span>@endif</td><td>{{ $t('days', ['from' => $d($line['from']), 'to' => $d($line['to']), 'n' => $n($line['nights'])]) }}</td>@if ($see)<td class="num">{{ $line['missing'] ? '' : $cash($line['price']) }}</td><td class="num">{{ $line['missing'] ? '' : $cash($line['paisa']) }}</td>@endif</tr>@endforeach
        @if ($see)<tr class="big"><td colspan="3">{{ $t('sheet.total') }}</td><td class="num">{{ $cash((int) $lines->sum('paisa')) }}</td></tr>@endif
    </tbody></table>
    @if ($rules !== [])<p style="margin:8px 0 2px;font-weight:700">{{ $t('sheet.rules') }}</p><ul style="margin:0;padding-left:18px">@foreach ($rules as $rule)<li>{{ $rule }}</li>@endforeach</ul>@endif
    <table style="margin-top:48px"><tr><td style="border:0">______________<br>{{ $t('sheet.sign') }}</td><td style="border:0;text-align:right">______________<br>{{ $t('sheet.sign_us') }}</td></tr></table>
@endsection
