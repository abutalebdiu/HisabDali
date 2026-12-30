{{--
    M85.02 One cycle: about how many fish, their weight, feed, deaths, sales,
    and what happened day by day. Its profit is a page of its own (M85.06). Added by hand
    (batch 47). Needs $batch, $cycle (or null), $card, $feed, $moved, $caught
    (or null), $stockings, $moves, $unpriced, $waiting, $deaths, $days, $may, $today.
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('fish_cycles.'.$k, $v); $n = fn ($v) => $w('now.n', ['n' => Display::quantity($v)]); $kg = fn ($v) => $w('now.kg', ['n' => Display::quantity($v)]);
    $op = $batch->operation; $runs = $batch->isRunning(); $heads = $card['heads']; $rest = $heads->counted - $heads->other - $heads->given - $heads->home;
    $weight = fn (float $v) => trim(view('fish_cycles::partials.of', ['kg' => $v])->render()); $pondOf = fn ($b) => $b->unit->asset->name;
    $cells = [[$w('now.alive'), $n(max(0, $heads->alive))], [$w('now.stocked'), $n($heads->in)], [$w('now.dead'), $n($heads->dead)]];
    if ($heads->sold > 0 || ($caught['kilos'] ?? 0) > 0) $cells[] = [$w('now.caught'), implode(' · ', array_filter([($caught['kilos'] ?? 0) > 0 ? $kg($caught['kilos']) : null, $heads->sold > 0 ? $n($heads->sold) : null]))];
    if ($moved['out'] > 0) $cells[] = [$w('now.moved_out'), $n($moved['out'])];
    if ($rest !== 0) $cells[] = [$w('now.other'), Display::quantity($rest)];
    if ($runs && $card['water'] !== null) $cells[] = [$w('now.water'), $kg($card['water'])];
    if ($feed['kg'] > 0) $cells[] = [$w('now.feed'), $kg(round($feed['kg'], 1))];
    $facts = array_filter([$cycle?->target_g ? $w('now.target', ['g' => $w('now.g', ['n' => Display::quantity($cycle->target_g)])]) : null, $cycle?->planned_end_on ? $w('now.until', ['day' => Display::date($cycle->planned_end_on)]) : null, $batch->source, $cycle?->was_there ? $w('now.was_there') : null]);
@endphp
<x-layouts.panel :title="$op->title">
    <a href="{{ route('panel.fish_cycles.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl"><a href="{{ route('panel.fish_ponds.show', $batch->livestock_unit_id) }}" class="hover:underline">{{ $pondOf($batch) }}</a>: {{ $op->title }}</h1>
    <p class="mb-1 text-sm text-gray-600">{{ $op->code }} · {{ $runs ? $w('now.since', ['day' => Display::date($op->starts_on)]) : $w('now.ended', ['day' => Display::date($op->ends_on)]) }}</p>
    <p class="mb-3 text-lg font-semibold">{{ $w('now.day', ['n' => Display::quantity($card['day'])]) }}</p>
    @error('reason')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror

    @if ($deaths)<p class="mb-3 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert">{{ $w('many_dead', ['day' => Display::date(CarbonImmutable::parse($deaths['day'])), 'of' => $n($deaths['of']), 'dead' => $n($deaths['dead'])]) }}</p>@endif
    <div class="max-w-3xl">@include('livestock::partials.waiting', ['waiting' => $waiting])</div>
    <dl class="mb-2 grid max-w-3xl grid-cols-2 gap-3 sm:grid-cols-4">@foreach ($cells as [$label, $value])<div class="card !p-3"><dt class="text-xs text-gray-600">{{ $label }}</dt><dd class="text-lg font-semibold">{{ $value }}</dd></div>@endforeach</dl>
    @if ($card['partly'] || $feed['some'])<p class="mb-2 max-w-3xl text-xs text-gray-600">{{ implode(' · ', array_filter([$card['partly'] ? $w('now.water').': '.$w('now.partly') : null, $feed['some'] ? $w('now.feed_some') : null])) }}</p>@endif

    @if ($runs)
        <div class="my-4 flex max-w-3xl flex-wrap gap-2">
            @if ($may['write'] && Route::has('panel.fish_daily.index'))<a href="{{ route('panel.fish_daily.index') }}" class="btn-primary">{{ $w('do.daily') }}</a>@endif
            @if ($may['write'] && Route::has('panel.fish_daily.weights'))<a href="{{ route('panel.fish_daily.weights', ['batch' => $batch->getKey()]) }}" class="btn-secondary">{{ $w('do.weight') }}</a>@endif
            @if ($may['sell'] && Route::has('panel.fish_sales.create'))<a href="{{ route('panel.fish_sales.create') }}" class="btn-secondary">{{ $w('do.sell') }}</a>@endif
            @if ($may['manage'])<a href="{{ route('panel.fish_cycles.more', $batch) }}" class="btn-secondary">{{ $w('do.more') }}</a><a href="{{ route('panel.fish_cycles.moving', $batch) }}" class="btn-secondary">{{ $w('do.move') }}</a><a href="{{ route('panel.fish_cycles.finish', $batch) }}" class="btn-secondary">{{ $w('do.finish') }}</a>@endif
        </div>
    @endif
    @if ($unpriced)<p class="mb-3 max-w-3xl rounded-lg bg-gray-50 px-3 py-2 text-sm">{{ $w('show.no_price') }} <a href="{{ route('panel.livestock_books.trades.create', ['kind' => 'buy', 'of' => 'b-'.$batch->getKey()]) }}" class="underline">{{ $w('show.write_price') }}</a></p>@endif

    <div class="max-w-3xl space-y-4">
        @if ($card['kinds'] !== [])<section class="card"><h2 class="mb-1 font-semibold">{{ $w('show.kinds') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($card['kinds'] as $k)<li class="flex items-start justify-between gap-3 py-2"><span class="font-medium">{{ $k['name'] }}</span><span class="text-right">{{ $w('now.about', ['n' => Display::quantity($k['alive'])]) }}<span class="block text-xs text-gray-600">{{ $k['weight'] ? $w('now.last_weight').' '.$weight($k['weight']['kg']).', '.$w('now.on', ['day' => Display::date(CarbonImmutable::parse($k['weight']['day']))]) : $w('now.no_weight') }}</span></span></li>@endforeach</ul></section>@endif

        @if ($may['money'] && $caught && ($caught['paisa'] > 0 || $caught['sent_kg'] > 0))<section class="card text-sm"><p class="flex justify-between gap-3"><span class="font-semibold">{{ $w('now.sold') }}</span><strong>{{ Money::show($caught['paisa']) }}</strong></p>@if ($caught['sent_kg'] > 0)<p class="mt-1 text-gray-600">{{ $w('now.sent') }}: {{ $kg($caught['sent_kg']) }}</p>@endif</section>@endif

        <section class="card"><h2 class="mb-1 font-semibold">{{ $w('show.stockings') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($stockings as $s)<li class="py-2">
                <p class="flex items-start justify-between gap-3"><span>{{ Display::date($s->done_on) }} · {{ $w('origins.'.$s->origin) }}@if ($s->source) · {{ $s->source }}@endif</span>@if ($may['money'] && $s->trade && ! $s->trade->isUndone())<a href="{{ route('panel.livestock_books.trades.show', $s->trade) }}" class="shrink-0 underline">{{ $w('show.price', ['sum' => Money::show($s->trade->total_paisa)]) }}</a>@endif</p>
                <ul class="text-gray-600">@foreach ($s->rows as $r)<li>{{ implode(' · ', array_filter([$r->name.' '.$w('now.pieces_n', ['n' => Display::quantity($r->heads)]), $r->kg ? $kg($r->kg) : null, $r->size, $r->dead ? $w('show.dead', ['n' => Display::quantity($r->dead)]) : null, $may['money'] && $r->own_value_paisa ? $w('show.worth', ['sum' => Money::show($r->own_value_paisa)]) : null])) }}</li>@endforeach</ul>
                @if ($s->note)<p class="text-gray-600">{{ $s->note }}</p>@endif
                @if ($runs && $may['manage'] && ($s->trade === null || $s->trade->isUndone() || $may['back']))<details class="mt-1"><summary class="cursor-pointer text-xs text-gray-600">{{ $w('do.back') }}</summary><form method="POST" action="{{ route('panel.fish_cycles.unstock', [$batch, $s]) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="grow"><label class="label" for="s-{{ $s->getKey() }}">{{ $w('fields.reason') }}</label><input id="s-{{ $s->getKey() }}" type="text" name="reason" maxlength="200" class="input" required></div><button type="submit" class="btn-secondary">{{ $w('do.back') }}</button></form></details>@endif
            </li>@endforeach</ul></section>

        @if ($moves->isNotEmpty())<section class="card"><h2 class="mb-1 font-semibold">{{ $w('show.moves') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($moves as $m)@php $out = (string) $m->from_batch_id === (string) $batch->getKey(); $other = $out ? $m->to : $m->from; @endphp<li class="py-2"><p>{{ Display::date($m->done_on) }} · <a href="{{ route('panel.fish_cycles.show', $other) }}" class="underline">{{ $w($out ? 'show.to' : 'show.from', ['pond' => $pondOf($other)]) }}</a>: {{ $m->rows->map(fn ($r) => trim($r->name.' '.$w('now.pieces_n', ['n' => Display::quantity($r->heads)])))->implode(', ') }}</p>
                @if ($runs && $may['manage'] && $other->operation->status === 'active')<details class="mt-1"><summary class="cursor-pointer text-xs text-gray-600">{{ $w('do.back') }}</summary><form method="POST" action="{{ route('panel.fish_cycles.unmove', [$batch, $m]) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="grow"><label class="label" for="m-{{ $m->getKey() }}">{{ $w('fields.reason') }}</label><input id="m-{{ $m->getKey() }}" type="text" name="reason" maxlength="200" class="input" required></div><button type="submit" class="btn-secondary">{{ $w('do.back') }}</button></form></details>@endif</li>@endforeach</ul></section>@endif

        @if ($days->isNotEmpty())<section class="card"><h2 class="mb-1 font-semibold">{{ $w('show.days') }}</h2>@include('livestock::partials.records', ['records' => $days->flatten(1)])<p class="mt-2 text-sm"><a href="{{ route('panel.livestock.records.index', ['of' => 'b-'.$batch->getKey()]) }}" class="underline">{{ $w('show.records') }}</a></p></section>@endif
        @if ($facts !== [] || $cycle?->note)<section class="card text-sm text-gray-700"><p>{{ implode(' · ', $facts) }}</p>@if ($cycle?->note)<p class="mt-1 whitespace-pre-line">{{ $cycle->note }}</p>@endif
            @if ($may['money'] && $cycle?->before_paisa)<p class="mt-1">{{ $w('now.before') }}: <strong>{{ Money::show($cycle->before_paisa) }}</strong></p>@endif</section>@endif
        @if ($may['money'])<p class="text-sm"><a href="{{ route('panel.fish_profit.show', $batch) }}" class="btn-secondary">{{ $w('show.profit_next') }}</a></p>@endif

        @if ($may['manage'])
            @if ($runs)<a href="{{ route('panel.fish_cycles.edit', $batch) }}" class="btn-secondary">{{ $w('do.edit') }}</a>
                <details class="card"><summary class="cursor-pointer font-semibold">{{ $w('do.cancel') }}</summary><p class="help mt-2">{{ $w('cancel_help') }}</p><form method="POST" action="{{ route('panel.fish_cycles.cancel', $batch) }}" class="mt-2 space-y-3" novalidate>@csrf <x-form.text name="reason" id="cancel-reason" :label="$w('fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ $w('do.cancel') }}</button></form></details>
            @else<details class="card"><summary class="cursor-pointer font-semibold">{{ $w('do.reopen') }}</summary><p class="help mt-2">{{ $w('reopen_help') }}</p><form method="POST" action="{{ route('panel.fish_cycles.reopen', $batch) }}" class="mt-2 space-y-3" novalidate>@csrf <x-form.text name="reason" id="reopen-reason" :label="$w('fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ $w('do.reopen') }}</button></form></details>@endif
        @endif
    </div>
</x-layouts.panel>
