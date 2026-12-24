{{--
    M48.06 A4: a draft for the meeting (marked so), or a published month for the notice board with the QR code of the page. Donors as on the
    page: only who agrees now is named. Needs $layout, $title, $account, $list, $code, $svg. Added by hand (batch 30).
--}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\MosquePublic\Support\Figures; use App\Support\Display;
    $p = fn (string $key, array $with = []) => __('mosque_public.public.'.$key, $with); $t = fn (string $key, array $with = []) => __('mosque_public.paper.'.$key, $with); $f = $account->figures;
@endphp
@section('head')<style>.mp-two{display:flex;gap:6mm;align-items:flex-start}.mp-two>div{flex:1}.mp-sum td{font-size:1.15em;font-weight:700}.mp h3{margin:10px 0 0;font-size:1.05em}.mp-words{white-space:pre-line;border:1px solid #999;padding:6px 8px;margin:8px 0}.mp-names{columns:2;margin:4px 0;padding-left:18px}.mp-qr{display:flex;gap:6mm;align-items:center;border-top:1px solid #111;margin-top:10px;padding-top:8px;break-inside:avoid}</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.mosque_public.show', $account) }}">{{ $account->monthLabel() }}</a>@if ($account->isPublished() && $svg === null) <span>{{ $t('no_code') }}</span>@endif @endsection
@section('body')
<div class="mp">
    @if ($account->isDraft())<p class="center"><strong>{{ $t('draft') }}</strong></p>
    @else<p class="center">{{ $p('approved', ['date' => Display::date($account->decided_on), 'posts' => $account->postsLabel()]) }}</p>@endif
    <table class="grid mp-sum"><tbody><tr>@foreach (['opening' => $f['opening'], 'in' => $f['in_total'], 'out' => $f['out_total'], 'closing' => $f['closing']] as $key => $paisa)<td class="center"><span style="display:block;font-size:.75em;font-weight:400">{{ $p($key) }}</span>{{ Figures::money($paisa) }}</td>@endforeach</tr></tbody></table>
    <div class="mp-two">
        @foreach (['in', 'out'] as $side)
            <div><h3>{{ $p($side.'_heads') }}</h3><table class="grid"><thead><tr><th>{{ $t('head') }}</th><th class="num">{{ $t('sum') }}</th></tr></thead><tbody>
                @forelse ($f[$side] as $head)<tr><td>{{ Figures::name($head) }}</td><td class="num">{{ Figures::money($head['paisa']) }}</td></tr>@empty<tr><td colspan="2">{{ $p('nothing_'.$side) }}</td></tr>@endforelse
            </tbody></table></div>
        @endforeach
    </div>
    @if (count($f['funds']) > 1)
        <h3>{{ $p('funds') }}</h3>
        <table class="grid"><thead><tr><th>{{ $t('fund') }}</th>@foreach (['opening', 'in', 'out', 'moved_in', 'moved_out', 'closing'] as $key)<th class="num" style="white-space:normal">{{ $p('fund.'.$key) }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($f['funds'] as $fund)<tr><td>{{ Figures::name($fund) }}</td>@foreach (['opening', 'in', 'out', 'moved_in', 'moved_out', 'closing'] as $key)<td class="num">{{ Figures::money($fund[$key]) }}</td>@endforeach</tr>@endforeach</tbody></table>
    @endif
    @if (filled($account->words))<p class="mp-words">{{ $account->words }}</p>@endif
    @if ($account->show_donors && ($list['named'] !== [] || $list['others']))
        <h3>{{ $p('donors') }}</h3>
        <ul class="mp-names">@foreach ($list['named'] as $giver)<li>{{ $giver['name'] }}@if ($giver['paisa'] !== null): {{ Figures::money($giver['paisa']) }}@endif</li>@endforeach
            @if ($list['others'])<li>{{ $p('others') }}@if ($list['others_paisa'] !== null): {{ Figures::money($list['others_paisa']) }}@endif</li>@endif</ul>
    @endif
    @if ($svg !== null)
        <div class="mp-qr"><div>{!! $svg !!}</div><div><p>{{ $t('scan') }}</p><p class="muted">{{ $t('number', ['site' => preg_replace('~^https?://~', '', route('qr.find')), 'number' => $code->numberText()]) }}</p></div></div>
    @endif
</div>
@endsection
