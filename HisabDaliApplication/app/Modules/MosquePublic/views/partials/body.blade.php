{{--
    M48.06 The accounts of one month, the same for strangers and for the look in the panel. Needs $account and $list (DonorList::show: only who
    agrees now is named). No id, mobile or address may ever come in here. Added by hand (batch 30).
--}}
@php
    use App\Modules\MosquePublic\Support\Figures; use App\Support\Display;
    $p = fn (string $key, array $with = []) => __('mosque_public.public.'.$key, $with);
    $f = $account->figures;
    $minus = min([0, $f['opening'], $f['closing'], ...array_column($f['in'], 'paisa'), ...array_column($f['out'], 'paisa'), ...array_column($f['funds'], 'opening'), ...array_column($f['funds'], 'closing')]) < 0;
@endphp
<h2 style="margin-top:0;font-size:22px">{{ $account->monthLabel() }}</h2>
@if ($account->published_at)<p class="note">{{ $p('approved', ['date' => Display::date($account->decided_on), 'posts' => $account->postsLabel()]) }}</p>@endif
<div class="big">
    @foreach (['opening' => $f['opening'], 'in' => $f['in_total'], 'out' => $f['out_total'], 'closing' => $f['closing']] as $key => $paisa)
        <div @class(['last' => $key === 'closing'])><span>{{ $p($key) }}</span><b>{{ Figures::money($paisa) }}</b></div>
    @endforeach
</div>
@foreach (['in', 'out'] as $side)
    @php $most = max(1, ...array_column($f[$side], 'paisa'), ...[1]); @endphp
    <section class="{{ $side }}">
        <h2>{{ $p($side.'_heads') }}</h2>
        @if ($f[$side] === [])<p class="note">{{ $p('nothing_'.$side) }}</p>
        @else<ul>@foreach ($f[$side] as $head)
            <li><div class="row"><span>{{ Figures::name($head) }}</span><b>{{ Figures::money($head['paisa']) }}</b></div><div class="bar" aria-hidden="true"><i style="width:{{ max(0, min(100, (int) round($head['paisa'] / $most * 100))) }}%"></i></div></li>
        @endforeach</ul>@endif
    </section>
@endforeach
@if (count($f['funds']) > 1)
    <h2>{{ $p('funds') }}</h2>
    @foreach ($f['funds'] as $fund)
        <div class="fund"><div class="row"><span><strong>{{ Figures::name($fund) }}</strong></span><b>{{ $p('fund.closing') }} {{ Figures::money($fund['closing']) }}</b></div>
            @foreach (['opening', 'in', 'out', 'moved_in', 'moved_out'] as $key)@if ($key === 'opening' || $fund[$key] !== 0)<div class="row"><span>{{ $p('fund.'.$key) }}</span><span>{{ Figures::money($fund[$key]) }}</span></div>@endif
            @endforeach</div>
    @endforeach
@endif
@if ($minus)<p class="note">{{ $p('minus') }}</p>@endif
@if (filled($account->words))<h2>{{ $p('words') }}</h2><p class="words">{{ $account->words }}</p>@endif
@if ($account->show_donors)
    <h2>{{ $p('donors') }}</h2>
    @if ($list['named'] === [] && ! $list['others'])<p class="note">{{ $p('donors_none') }}</p>
    @else<ul>@foreach ($list['named'] as $giver)<li class="row"><span>{{ $giver['name'] }}</span>@if ($giver['paisa'] !== null)<b>{{ Figures::money($giver['paisa']) }}</b>@endif</li>@endforeach
        @if ($list['others'])<li><div class="row"><span>{{ $p('others') }}</span>@if ($list['others_paisa'] !== null)<b>{{ Figures::money($list['others_paisa']) }}</b>@endif</div><p class="note">{{ $p('others_help') }}</p></li>@endif</ul>@endif
    <p class="note">{{ $p('thanks') }}</p>
@endif
