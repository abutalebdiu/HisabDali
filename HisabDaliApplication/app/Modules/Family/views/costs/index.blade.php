{{-- M53.02 A month of the costs of a family, as far as the reader may see (Support\FamilyMonth). Added by hand (batch 32). --}}
@php
    use App\Modules\Family\Support\FamilyCosts;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('family.costs.'.$k, $v);
    $own = $rights->sees === 'own';
    $with = array_filter(['for' => $only]);
    $whose = fn (?string $id) => $id === null ? $w('common') : ($names[$id] ?? '');
    $most = max(1, ...array_map(fn ($h) => $h['paisa'], $heads) ?: [1]);
@endphp
<x-layouts.panel :title="$w($own ? 'title_own' : 'title')">
    <h1 class="mb-3 text-xl font-semibold">{{ $w($own ? 'title_own' : 'title') }}</h1>
    @if ($rights->writes())
        <div class="mb-4 flex flex-wrap gap-2">
            <a href="{{ route('panel.family_costs.create') }}" class="btn-primary px-5 py-3 text-base">{{ $w('write') }}</a>
            <a href="{{ route('panel.family_costs.give') }}" class="btn-secondary px-5 py-3 text-base">{{ $w('give') }}</a>
        </div>
    @endif
    @include('family::partials.months', ['route' => 'panel.family_costs.index', 'with' => $with])

    @if (count($sums) > 1 || $rights->seesShared())
        <section class="card mb-4 max-w-2xl">
            <p class="text-sm text-gray-600">{{ $w('total_all') }}</p><p class="text-2xl font-semibold">{{ Money::signed($total) }}</p>
            <h2 class="mt-3 font-semibold">{{ $w('who') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100">
                @foreach ($sums as $id => $paisa)
                    <li><a href="{{ route('panel.family_costs.index', ['month' => $month, 'for' => $id]) }}" @class(['flex justify-between gap-3 py-2', 'font-semibold' => $only === (string) $id])><span>{{ $id === FamilyCosts::COMMON ? $w('common_long') : ($names[$id] ?? '') }}</span><span>{{ Money::signed($paisa) }}</span></a></li>
                @endforeach
            </ul>
            @if ($only !== null)<a class="btn-link !px-0" href="{{ route('panel.family_costs.index', ['month' => $month]) }}">{{ $w('all') }}</a>@endif
        </section>
    @endif

    @if ($shares !== [])
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ __('family.share.title') }}</h2>
            <div class="overflow-x-auto"><table class="table"><thead><tr>@foreach (['name', 'part', 'own', 'given', 'more'] as $c)<th>{{ __('family.share.columns.'.$c) }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($shares as $s)<tr><td>{{ $rights->seesAll() ? $s['name'] : $w('mine') }}</td><td>{{ Money::show($s['part']) }}</td><td>{{ Money::show($s['own']) }}</td><td>{{ Money::show($s['given']) }}</td><td>{{ $s['more'] === 0 ? __('family.share.even') : __('family.share.'.($s['more'] > 0 ? 'gave_more' : 'gave_less'), ['sum' => Money::show(abs($s['more']))]) }}</td></tr>@endforeach</tbody></table></div>
            <p class="help">{{ __('family.share.note') }}</p></section>
    @endif

    @if ($heads !== [])
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('heads') }}@if ($only !== null) · {{ $whose($only === FamilyCosts::COMMON ? null : $only) }}@endif</h2>
            <ul class="mt-2 space-y-2">@foreach ($heads as $h)<li><span class="flex justify-between gap-3 text-sm"><span>{{ $h['name'] }}</span><span>{{ Money::signed($h['paisa']) }}</span></span><span class="mt-1 block h-2 rounded bg-emerald-600" style="width: {{ max(1, min(100, (int) round(max(0, $h['paisa']) * 100 / $most))) }}%"></span></li>@endforeach</ul></section>
    @endif

    <section class="card mb-4 max-w-2xl">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ $w('list') }}</h2>
            @if ($rows !== [])<span class="flex gap-2"><a class="btn-link" href="{{ route('panel.family_costs.print', ['month' => $month] + $with) }}">{{ $w('print') }}</a><a class="btn-link" href="{{ route('panel.family_costs.export', ['month' => $month] + $with) }}">{{ $w('excel') }}</a></span>@endif</div>
        @if ($rows === [])<p class="mt-2 text-gray-600">{{ $w('none') }}</p>@endif
        <ul class="mt-1 divide-y divide-gray-100">
            @foreach ($rows as $r)
                <li class="py-2">
                    <span class="flex justify-between gap-3"><span class="font-medium">{{ $r['heads'] }}</span><span class="font-semibold">{{ Money::signed($r['paisa']) }}</span></span>
                    <span class="block text-sm text-gray-600">{{ Display::date($r['day']) }} · {{ $rights->seesAll() && ! $r['marked'] ? $w('unmarked') : $whose($r['member_id']) }}@if ($r['words'] !== null && $r['words'] !== '') · {{ $r['words'] }}@endif</span>
                    @if ($r['paid_by'] !== null)<span class="block text-xs text-gray-500">{{ $rights->seesAll() ? $w('paid_by', ['name' => $names[$r['paid_by']] ?? '']) : $w('paid_by_me') }}</span>@endif
                    @if ($r['id'] !== null && $r['plain'] && ($rights->manages() || ($rights->writes() && $r['created_by'] === $userId)))<a class="btn-link !px-0 text-sm" href="{{ route('panel.family_costs.edit', $r['id']) }}">{{ $w('fix') }}</a>@endif
                </li>
            @endforeach
        </ul>
    </section>

    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w($rights->seesAll() ? 'given' : 'given_mine') }}</h2><p class="help">{{ $w('given_help') }}</p>
        @if ($rights->seesAll())@allowed('home.family.remit.view')<p class="help">{{ __('family_remits.given_apart') }} <a class="btn-link !px-0" href="{{ route('panel.family_remits.index') }}">{{ __('family_remits.title') }}</a></p>@endallowed @endif
        @if ($given === [])<p class="mt-1 text-gray-600">{{ $rights->seesAll() ? $w('given_none') : Money::show(0) }}</p>@endif
        <ul class="mt-1 divide-y divide-gray-100">@foreach ($given as $id => $paisa)<li class="flex justify-between gap-3 py-2"><span>{{ $id === '' ? $w('given_nobody') : ($names[$id] ?? '') }}</span><span class="font-semibold">{{ Money::show($paisa) }}</span></li>@endforeach</ul>
        @if ($gifts !== [])
            <h3 class="mt-3 text-sm font-semibold">{{ $w('gifts') }}</h3>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($gifts as $g)<li class="flex justify-between gap-3 py-2"><span>{{ Display::date($g['day']) }}@if ($rights->seesAll()) · {{ $names[$g['paid_by'] ?? ''] ?? $w('given_nobody') }}@endif @if ($g['words']) · {{ $g['words'] }}@endif</span><span>{{ Money::show($g['paisa']) }} @if ($rights->manages() || ($rights->writes() && $g['created_by'] === $userId))<a class="btn-link" href="{{ route('panel.family_costs.edit', $g['id']) }}">{{ $w('fix') }}</a>@endif</span></li>@endforeach</ul>
        @endif
    </section>

    @if ($rights->manages())
        <p class="flex flex-wrap gap-3"><a class="btn-link !px-0" href="{{ route('panel.family_costs.marks', ['month' => $month]) }}">{{ $w('marks') }}</a>
            @allowed('home.family.member.manage')<a class="btn-link !px-0" href="{{ route('panel.family_costs.shares') }}">{{ $w('shares') }}</a>@endallowed</p>
    @endif
    @if ($purse !== null && $rights->writes())<p class="help mt-3 max-w-2xl">{{ $w('own_book', ['name' => $purse]) }}</p>@endif
    <p class="mt-3"><a class="btn-link !px-0" href="{{ route('panel.family_members.rights') }}">{{ __('family.members.who_sees') }}</a></p>
</x-layouts.panel>
