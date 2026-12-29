{{-- M53.05 One month of the family, warm and short; a part the reader may not see is null and is not spoken of. Needs $s (Support\MonthSummary::of), $head, $news. Added by hand (batch 33). --}}
@php
    use App\Modules\Family\Support\FamilyCosts; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('family_summary.'.$k, $v); $moves = array_filter($s['moves'] ?? []); $own = $s['sees'] === 'own';
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold">{{ $w('title') }}</h1>
    @include('family::partials.months', ['route' => 'panel.family_summary.index', 'with' => [], 'label' => $s['label'], 'before' => $s['before'], 'after' => $s['after']])
    @if ($s['running'])<p class="mb-3 text-sm text-gray-600">{{ $w('running') }}</p>@endif
    @if ($s['word'] !== null)<section class="card mb-4 max-w-2xl !border-emerald-200 bg-emerald-50"><h2 class="text-sm text-emerald-900">{{ $w('word') }}</h2><p class="mt-1 whitespace-pre-line text-lg">{{ $s['word'] }}</p></section>@endif

    @if ($s['money'] !== null)
        <section class="card mb-4 max-w-2xl"><dl class="grid grid-cols-2 gap-3 sm:grid-cols-3"><div><dt class="text-sm text-gray-600">{{ $w('in') }}</dt><dd class="text-lg font-semibold">{{ Money::show($s['money']['in']) }}</dd></div><div><dt class="text-sm text-gray-600">{{ $w('out') }}</dt><dd class="text-lg font-semibold">{{ Money::show($s['money']['out']) }}</dd></div>
            <div><dt class="text-sm text-gray-600">{{ $w($s['money']['left'] < 0 ? 'short' : 'left') }}</dt><dd class="text-lg font-semibold">{{ Money::show(abs($s['money']['left'])) }}</dd></div></dl>
            <p class="mt-2 text-sm">{{ $w(match (true) { $s['money']['in'] === 0 && $s['money']['out'] === 0 => 'say.empty', $s['money']['left'] > 0 => 'say.left', $s['money']['left'] < 0 => 'say.short', default => 'say.even' }) }}</p></section>
    @endif

    @if (($s['abroad']['came'] ?? 0) > 0)
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('abroad') }}</h2><p class="mt-1">{{ $w('abroad_came', ['sum' => Money::show($s['abroad']['came']), 'left' => Money::show($s['abroad']['left'])]) }}</p>
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($s['abroad']['heads'] as $h)<li class="flex justify-between gap-3 py-2"><span>{{ $h['name'] }}</span><span>{{ Money::show($h['paisa']) }}</span></li>@endforeach</ul><a class="btn-link !px-0 text-sm" href="{{ route('panel.family_remits.index') }}">{{ $w('look') }}</a></section>
    @endif

    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w($own ? 'costs_own' : 'costs') }}</h2>
        @if ($s['total'] === 0)<p class="mt-1 text-gray-600">{{ $w('no_costs') }}</p>
        @else
            <ul class="mt-1 divide-y divide-gray-100">@foreach ($s['sums'] as $id => $paisa)<li class="flex justify-between gap-3 py-2"><span>{{ $id === FamilyCosts::COMMON ? __('family.costs.common_long') : ($s['names'][$id] ?? '') }}</span><span class="font-semibold">{{ Money::signed($paisa) }}</span></li>@endforeach</ul>
            <h3 class="mt-3 text-sm font-semibold">{{ $w('heads') }}</h3>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($s['heads'] as $h)<li class="flex justify-between gap-3 py-2"><span>{{ $h['name'] }}</span><span>{{ Money::signed($h['paisa']) }}</span></li>@endforeach</ul>
        @endif
        <a class="btn-link !px-0 text-sm" href="{{ route('panel.family_costs.index', ['month' => $s['month']]) }}">{{ $w('look') }}</a></section>

    @if ($s['grew'] !== [] || $s['shrank'] !== [])
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('changes') }}</h2><p class="help">{{ $w($s['same_days'] ? 'same_days' : 'against') }}</p>
            <ul class="mt-1 space-y-1">@foreach ($s['shrank'] as $c)<li>{{ $w('shrank', ['name' => $c['name'], 'sum' => Money::show($c['paisa'])]) }}</li>@endforeach @foreach ($s['grew'] as $c)<li>{{ $w('grew', ['name' => $c['name'], 'sum' => Money::show($c['paisa'])]) }}</li>@endforeach</ul></section>
    @endif

    @if ($s['budget'] !== null || $s['year'] !== null)
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('budgets') }}</h2>
            @if ($s['budget'])<p class="mt-1"><a class="btn-link !px-0" href="{{ route('panel.budgets.index', ['month' => $s['month']]) }}">{{ $w('budget_month') }}</a>: {{ $w($s['budget']['left'] < 0 ? 'budget_over' : 'budget_left', ['n' => Display::number($s['budget']['percent']), 'sum' => Money::show(abs($s['budget']['left']))]) }}</p>@endif
            @if ($s['year'])<p class="mt-1"><a class="btn-link !px-0" href="{{ route('panel.family_year.index', ['plan' => $s['year']['id']]) }}">{{ $w('budget_year', ['year' => $s['year']['label']]) }}</a>: {{ $w($s['year']['left'] < 0 ? 'budget_over' : 'budget_left', ['n' => Display::number($s['year']['percent']), 'sum' => Money::show(abs($s['year']['left']))]) }}@if ($s['year']['look'] > 0) {{ $w('year_look', ['n' => Display::number($s['year']['look'])]) }}@endif</p>@endif</section>
    @endif

    @if ($moves !== [])<section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('moves') }}</h2><ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($moves as $k => $paisa)<li class="flex justify-between gap-3 py-2"><span>{{ $w('move.'.$k) }}</span><span class="font-semibold">{{ Money::show($paisa) }}</span></li>@endforeach</ul></section>@endif
    @if (($s['bills'] ?? []) !== [])<section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('bills') }}</h2><ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($s['bills'] as $b)<li class="flex justify-between gap-3 py-2"><span>{{ $b['name'] }} · {{ Display::date($b['day']) }}</span><span class="font-semibold">{{ $b['sum'] === null ? $w('sum_later') : Money::show($b['sum']) }}</span></li>@endforeach</ul><a class="btn-link !px-0 text-sm" href="{{ route('panel.recurring_bills.index') }}">{{ $w('look') }}</a></section>@endif
    @if (($s['next'] ?? []) !== [])<section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('next') }}</h2><ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($s['next'] as $n)<li class="flex justify-between gap-3 py-2"><span>{{ $n['name'] }} <span class="text-gray-500">· {{ $w('kinds.'.$n['kind']) }}</span></span><span class="font-semibold">{{ $n['sum'] === null ? $w('sum_later') : Money::show($n['sum']) }}</span></li>@endforeach</ul></section>@endif

    <p class="mb-4 flex flex-wrap gap-3 text-sm"><a class="btn-link !px-0" href="{{ route('panel.family_summary.print', ['month' => $s['month']]) }}">{{ __('family.costs.print') }}</a><a class="btn-link !px-0" href="{{ route('panel.family_summary.export', ['month' => $s['month']]) }}">{{ __('family.costs.excel') }}</a></p>
    @if ($head)
        <form method="POST" action="{{ route('panel.family_summary.word') }}" class="card mb-4 max-w-2xl">@csrf<input type="hidden" name="month" value="{{ $s['month'] }}">
            <x-form.textarea name="words" :label="$w('word_write', ['month' => $s['label']])" :value="$s['word']" :help="$w('word_help')" maxlength="500" rows="3" /><button type="submit" class="btn-secondary mt-2">{{ __('ui.save') }}</button></form>
        <form method="POST" action="{{ route('panel.family_summary.setting') }}" class="card max-w-2xl">@csrf<label class="flex items-start gap-2"><input type="checkbox" name="summary_news" value="1" class="mt-1" @checked($news)> <span>{{ $w('news') }}</span></label><button type="submit" class="btn-secondary mt-2">{{ __('ui.save') }}</button></form>
    @endif
</x-layouts.panel>
