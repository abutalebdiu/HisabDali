{{-- M49.01 The certificate of the shares of one member. Needs what ShareController::certificate gives. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\PrintTemplates\Support\PrintLayout; use Illuminate\Support\Carbon; $l = $layout['language']; $t = fn (string $k, array $v = []) => __('coop_members.certificate.'.$k, $v, $l); $m = fn (int $p) => PrintLayout::money($layout, $p); $n = fn ($v) => PrintLayout::num($layout, $v); @endphp
@section('tools')<a class="alt" href="{{ route('panel.coop_members.show', $party) }}">{{ __('coop_members.receipt.member') }}</a>@endsection
@section('body')
    @if ($settings['reg_number'])<p class="center muted">{{ $t('reg', ['number' => $n($settings['reg_number']), 'date' => $settings['reg_on'] ? PrintLayout::date($layout, Carbon::parse($settings['reg_on'])) : '—']) }}</p>@endif
    <p style="margin:28px 0 12px;font-size:1.15em;line-height:1.9">{{ $t('text', ['name' => $party->name, 'number' => $number ? $n($number) : '—', 'date' => $docDate, 'business' => $business->name, 'n' => $n($shares['count'])]) }}</p>
    @if ($row->guardian)<p>{{ $t('text_guardian', ['name' => $row->guardian]) }}</p>@endif
    <table><tr><td>{{ $t('paid') }}</td><td class="num">{{ $m($shares['paisa']) }}</td></tr>@if ($shares['due'] > 0)<tr><td>{{ $t('due') }}</td><td class="num">{{ $m($shares['due']) }}</td></tr>@endif</table>
    <div class="signatures" style="margin-top:90px">@foreach ((array) $t('signs') as $sign)<div>{{ $sign }}</div>@endforeach</div>
@endsection
