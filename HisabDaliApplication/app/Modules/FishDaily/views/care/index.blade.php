{{-- M85.03 What was given to which pond, and work from before the fish came. Needs $rows, $period, $ponds, $pond, $before, $loose (ponds with something that no cycle has), $waiting, $mayWrite, $sees. Added by hand (batch 47). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\StockPick; use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('fish_daily.care.'.$k, $v); $here = route('panel.fish_daily.care'); $chip = 'rounded-full border px-3 py-1';
    $on = 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium'; $off = 'border-gray-200 bg-white text-gray-600';
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>
    @include('fish_daily::partials.nav', ['at' => 'care'])
    @foreach ($waiting as $name => $w8)<div class="max-w-3xl"><p class="text-sm font-medium">{{ $w('waiting', ['pond' => $name]) }}</p>@include('livestock::partials.waiting', ['waiting' => $w8])</div>@endforeach
    @if ($mayWrite)<p class="mb-4"><a href="{{ route('panel.fish_daily.care.create', $pond ? ['pond' => $pond->id] : []) }}" class="btn-primary">{{ $w('new') }}</a></p>@endif

    @if ($before->isNotEmpty())
        <section class="card mb-4 max-w-3xl" aria-labelledby="before-title"><h2 id="before-title" class="font-semibold">{{ __('fish_daily.before.title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('fish_daily.before.help') }}</p>
            @foreach ($before as $b)
                @foreach (['open' => 'join', 'own' => 'part'] as $part => $do)
                    @if ($b->{$part}['records']->isNotEmpty() || $b->{$part}['costs']->isNotEmpty())
                        <div class="mt-3 border-t border-gray-100 pt-3 text-sm"><p class="font-medium">{{ \App\Modules\FishDaily\Support\Ponds::name($b->pond->batch) }}@if ($part === 'own') <span class="font-normal text-gray-600">({{ __('fish_daily.before.own') }})</span>@endif</p>
                            <ul class="mt-1 space-y-1 text-gray-700">@foreach ($b->{$part}['records'] as $r)<li>{{ Display::date($r->done_on) }}: @include('livestock::partials.what', ['r' => $r])</li>@endforeach
                                @foreach ($b->{$part}['costs'] as $c)<li>{{ Display::date(CarbonImmutable::parse($c->day)) }}: {{ \App\Modules\FishDaily\Support\PondCosts::said($c->kind, $c->words) }}@if ($sees) · {{ Money::show($c->paisa) }}@endif</li>@endforeach</ul>
                            @if ($mayWrite)<form method="POST" action="{{ route('panel.fish_daily.care.'.$do, $b->pond->batch) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ __('fish_daily.before.'.$do) }}</button></form>@endif</div>
                    @endif
                @endforeach
            @endforeach
        </section>
    @endif

    @if ($loose->isNotEmpty())<section class="card mb-4 max-w-3xl text-sm"><h2 class="font-semibold">{{ __('fish_daily.of_cycle.which') }}</h2><p class="mt-1 text-gray-600">{{ __('fish_daily.of_cycle.see') }}</p>
        <p class="mt-2 flex flex-wrap gap-2">@foreach ($loose as $p)<a href="{{ route('panel.fish_ponds.show', $p->id).'#of-cycle' }}" class="btn-secondary">{{ $p->name }}</a>@endforeach</p></section>@endif

    @if ($ponds->count() > 1)<nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('fish_daily.fields.batch') }}"><a href="{{ $here.'?'.http_build_query($period->query()) }}" @class([$chip, $on => $pond === null, $off => $pond !== null])>{{ $w('all') }}</a>@foreach ($ponds as $p)<a href="{{ $here.'?'.http_build_query(['pond' => $p->id] + $period->query()) }}" @class([$chip, $on => $pond?->id === $p->id, $off => $pond?->id !== $p->id])>{{ $p->name }}</a>@endforeach</nav>@endif
    @include('poultry_daily::partials.period', ['url' => $here, 'keep' => $pond ? ['pond' => $pond->id] : []])
    @if ($rows->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">
            @foreach ($rows as $r)<li><a href="{{ route('panel.livestock.records.show', $r->record) }}" class="block px-4 py-3">
                <span class="flex justify-between gap-3"><strong>{{ implode(' · ', array_filter([$w('whats.'.$r->what), $r->record->detail('name'), $r->qty ? StockPick::amount($r->qty, $r->record->unit) : null])) }}</strong>@if ($sees && $r->cost > 0)<strong>{{ Money::show($r->cost) }}</strong>@endif</span>
                <span class="block text-gray-600">{{ implode(' · ', array_filter([Display::date($r->record->done_on), $w(count($r->ponds) > 1 ? 'for_n' : 'for', ['n' => Display::number(count($r->ponds)), 'ponds' => implode(', ', $r->ponds)]), $r->record->detail('seen'), $r->record->detail('by_whom')])) }}</span></a></li>@endforeach
        </ul>
    @endif
    <p class="help mt-4 max-w-2xl">{{ $w('advice') }}</p>
</x-layouts.panel>
