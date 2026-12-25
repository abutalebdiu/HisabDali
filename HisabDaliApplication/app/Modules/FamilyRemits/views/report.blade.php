{{-- M53.04 Money from abroad of a time: by sender, month, way, and what it went to. Needs $made, $from, $until, $sender, $today, $with. Added by hand (batch 33). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('family_remits.'.$k, $v);
    $parts = ['by_sender' => array_map(fn ($s) => [$s['name'] ?? $w('no_sender'), $s['paisa']], array_values($made['senders'])),
        'by_month' => array_map(fn ($m, $p) => [__('family.months.'.(int) substr($m, 5)).' '.Display::digits(substr($m, 0, 4)), $p], array_keys($made['months']), $made['months']),
        'by_way' => array_map(fn ($k, $p) => [$k === '' ? $w('ways.none') : $w('ways.'.$k), $p], array_keys($made['ways']), $made['ways']),
        'went' => array_map(fn ($h) => [$h['name'], $h['paisa']], $made['heads'])];
@endphp
<x-layouts.panel :title="$w('report')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.family_remits.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold">{{ $w('report') }}</h1>
    <form method="GET" action="{{ route('panel.family_remits.report') }}" class="card mb-4 flex max-w-2xl flex-wrap items-end gap-3">@if ($sender)<input type="hidden" name="sender" value="{{ $sender }}">@endif
        <div><label class="label" for="from">{{ $w('from') }}</label><input type="date" id="from" name="from" value="{{ $from }}" class="input"></div><div><label class="label" for="until">{{ $w('until') }}</label><input type="date" id="until" name="until" value="{{ $until }}" max="{{ $today }}" class="input"></div><button type="submit" class="btn-secondary">{{ $w('look') }}</button></form>
    <section class="card mb-4 max-w-2xl"><dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">@foreach (['came' => $made['came'], 'spent' => $made['used'] - $made['put_away'], 'put_away' => $made['put_away'], 'left' => $made['left']] as $k => $paisa)<div><dt class="text-gray-600">{{ $w($k) }}</dt><dd class="text-lg font-semibold">{{ Money::show($paisa) }}</dd></div>@endforeach</dl>
        @if ($made['incentive'] > 0)<p class="mt-2 text-sm">{{ $w('incentive_part', ['sum' => Money::show($made['incentive'])]) }}</p>@endif<p class="help">{{ $w('report_help') }}</p>
        <p class="mt-2 flex gap-3 text-sm"><a class="btn-link !px-0" href="{{ route('panel.family_remits.report.print', $with) }}">{{ __('family.costs.print') }}</a><a class="btn-link !px-0" href="{{ route('panel.family_remits.report.export', $with) }}">{{ __('family.costs.excel') }}</a>@if ($sender)<a class="btn-link !px-0" href="{{ route('panel.family_remits.report', ['from' => $from, 'until' => $until]) }}">{{ $w('all_senders') }}</a>@endif</p></section>
    <div class="grid max-w-4xl gap-4 sm:grid-cols-2">@foreach ($parts as $k => $rows)<section class="card"><h2 class="font-semibold">{{ $w($k) }}</h2>@if ($rows === [])<p class="mt-1 text-sm text-gray-600">{{ $w('nothing') }}</p>@endif
        <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($rows as $i => [$name, $paisa])<li class="flex justify-between gap-3 py-2"><span>@if ($k === 'by_sender' && ($id = array_keys($made['senders'])[$i]) !== '')<a class="btn-link !px-0" href="{{ route('panel.family_remits.report', ['from' => $from, 'until' => $until, 'sender' => $id]) }}">{{ $name }}</a>@else{{ $name }}@endif</span><span class="font-semibold">{{ Money::show($paisa) }}</span></li>@endforeach</ul></section>@endforeach</div>
</x-layouts.panel>
