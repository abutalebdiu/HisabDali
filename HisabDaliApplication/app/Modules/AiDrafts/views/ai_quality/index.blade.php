{{--
    M36.08 "মান" — AI draft quality (PG-D18, platform admin). Added by hand (no generated CRUD for a report page):
    period and filters (kind, input mode, prompt version); the BR-M36.08-01 measures with "—" for a zero
    denominator and the small-sample note (MSG-M36.08-11); alerts of BR-M36.08-03 as they stand now; field error
    rates; per way of entering (typed, spoken, photo: M36.03), per kind, per prompt version and weekly tables; retention; review verdict counts; CSV export.
    Phone: cards; wider: tables. No text, user or business name is shown here.
--}}
@use('App\Support\Display')
@use('App\Modules\Ledger\Support\Money')
@php
    $pct = fn (?string $r) => $r === null ? '—' : Display::number($r).'%';
    $n = fn ($v) => $v === null ? '—' : Display::number((string) $v);
    $ms = fn (?int $v) => $v === null ? '—' : __('ai_quality.ms', ['n' => Display::number((string) $v)]);
@endphp

<x-layouts.admin :title="__('ai_quality.title')">
    @include('ai_drafts::ai_quality._nav', ['current' => 'quality'])

    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('ai_quality.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-3xl">{{ __('ai_quality.intro') }}</p>

    <form method="GET" action="{{ route('admin.ai_quality.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <div><label for="from" class="label">{{ __('ai_quality.from') }}</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}" class="input w-auto"></div>
        <div><label for="to" class="label">{{ __('ai_quality.to') }}</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}" class="input w-auto"></div>
        <div>
            <label for="kind" class="label">{{ __('ai_quality.kind') }}</label>
            <select id="kind" name="kind" class="input w-auto">
                <option value="">{{ __('ai_quality.all') }}</option>
                @foreach ($kinds as $k)<option value="{{ $k }}" @selected(($filters['kind'] ?? null) === $k)>{{ __('ai_drafts.kinds.'.$k) }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="mode" class="label">{{ __('ai_quality.mode') }}</label>
            <select id="mode" name="mode" class="input w-auto">
                <option value="">{{ __('ai_quality.all') }}</option>
                @foreach (\App\Modules\AiDrafts\Models\AiDraft::MODES as $mode)<option value="{{ $mode }}" @selected(($filters['mode'] ?? null) === $mode)>{{ __('ai_drafts.modes.'.$mode) }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="prompt_version" class="label">{{ __('ai_quality.prompt_version') }}</label>
            <select id="prompt_version" name="prompt_version" class="input w-auto">
                <option value="">{{ __('ai_quality.all') }}</option>
                @foreach ($versions as $v)<option value="{{ $v }}" @selected(($filters['prompt_version'] ?? null) === $v)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <button type="submit" class="btn-primary">{{ __('ai_quality.show') }}</button>
        <a href="{{ route('admin.ai_quality.export', request()->query()) }}" class="btn-secondary">{{ __('ai_quality.export') }}</a>
    </form>
    @error('from')<p class="error mb-4">{{ $message }}</p>@enderror

    @if ($alerts !== [])
        <section class="card mb-4 border-amber-300 bg-amber-50">
            <h2 class="font-semibold text-amber-900">{{ __('ai_quality.alerts_title') }}</h2>
            <ul class="mt-1 list-disc pl-5 text-sm text-amber-900">
                @foreach ($alerts as $alert)<li>@if ($alert['mode'] ?? null){{ __('ai_drafts.modes.'.$alert['mode']) }}: @endif{{ __('ai_quality.alerts.'.$alert['key'], $alert['params']) }}</li>@endforeach
            </ul>
        </section>
    @endif

    <section class="card mb-4">
        <h2 class="font-semibold text-gray-900 mb-2">{{ __('ai_quality.outcomes') }}</h2>
        @if ($m['D'] < $minSample)
            <p class="mb-2 text-xs text-amber-800">{{ __('ai_quality.small_sample', ['d' => $n($m['D']), 'min' => $n($minSample)]) }}</p>
        @endif
        <dl class="grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
            @foreach (['unchanged_rate', 'edited_rate', 'discard_rate', 'wrong_rate', 'abandon_rate', 'question_rate', 'failure_rate'] as $key)
                <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('ai_quality.measures.'.$key) }}</dt><dd class="text-lg font-bold text-gray-900">{{ $pct($m[$key]) }}</dd></div>
            @endforeach
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('ai_quality.measures.latency') }}</dt><dd class="font-bold text-gray-900">{{ __('ai_quality.latency_pair', ['p50' => $ms($m['latency_p50']), 'p90' => $ms($m['latency_p90'])]) }}</dd></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('ai_quality.measures.cost_per_confirmed_paisa') }}</dt><dd class="font-bold text-gray-900">{{ $m['cost_per_confirmed_paisa'] === null ? '—' : Money::show((int) $m['cost_per_confirmed_paisa']) }}</dd>
                @if ($m['cost_per_confirmed_usd'] !== null)<dd class="text-xs text-gray-500">${{ Display::number(number_format($m['cost_per_confirmed_usd'], 6, '.', '')) }}</dd>@endif
            </div>
        </dl>
        <p class="mt-3 text-xs text-gray-500">
            @foreach (['U', 'E', 'X', 'X_cm', 'A', 'P', 'F', 'C', 'D'] as $s){{ __('ai_quality.symbols.'.$s) }} {{ $n($m[$s]) }}@if (! $loop->last) · @endif @endforeach
        </p>
    </section>

    <section class="card mb-4">
        <h2 class="font-semibold text-gray-900 mb-2">{{ __('ai_quality.fields_title') }}</h2>
        @if (($m['fields'] ?? []) === [])
            <p class="text-sm text-gray-600">{{ __('ai_quality.none') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('ai_quality.field') }}</th><th class="text-right">{{ __('ai_quality.n_f') }}</th><th class="text-right">{{ __('ai_quality.e_f') }}</th><th class="text-right">{{ __('ai_quality.rate') }}</th></tr></thead>
                    <tbody>
                        @foreach ($m['fields'] as $field => $f)
                            <tr><td>{{ __('ai_drafts.paths.'.$field) }}</td><td class="text-right">{{ $n($f['n']) }}</td><td class="text-right">{{ $n($f['edited']) }}</td><td class="text-right">{{ $pct($f['rate']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @foreach (['by_mode' => 'modes_title', 'by_kind' => 'kinds_title', 'by_version' => 'versions_title'] as $group => $title)
        @php
            $names = fn ($label) => match ($group) { 'by_kind' => __('ai_drafts.kinds.'.$label), 'by_mode' => __('ai_drafts.modes.'.$label), default => $label };
        @endphp
        <section class="card mb-4">
            <h2 class="font-semibold text-gray-900 mb-2">{{ __('ai_quality.'.$title) }}</h2>
            @if (($m[$group] ?? []) === [])
                <p class="text-sm text-gray-600">{{ __('ai_quality.none') }}</p>
            @else
                <div class="space-y-2 sm:hidden">
                    @foreach ($m[$group] as $label => $g)
                        <div class="rounded-lg bg-gray-50 px-3 py-2 text-sm">
                            <p class="font-medium">{{ $names($label) }}</p>
                            <p class="text-gray-600">{{ __('ai_quality.row_line', ['c' => $n($g['C']), 'u' => $pct($g['unchanged_rate']), 'w' => $pct($g['wrong_rate']), 'f' => $pct($g['failure_rate'])]) }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="overflow-x-auto hidden sm:block">
                    <table class="table">
                        <thead><tr><th></th><th class="text-right">C</th><th class="text-right">D</th><th class="text-right">{{ __('ai_quality.measures.unchanged_rate') }}</th><th class="text-right">{{ __('ai_quality.measures.wrong_rate') }}</th><th class="text-right">{{ __('ai_quality.measures.failure_rate') }}</th><th class="text-right">{{ __('ai_quality.measures.latency_p90') }}</th></tr></thead>
                        <tbody>
                            @foreach ($m[$group] as $label => $g)
                                <tr>
                                    <td>{{ $names($label) }}</td>
                                    <td class="text-right">{{ $n($g['C']) }}</td><td class="text-right">{{ $n($g['D']) }}</td>
                                    <td class="text-right">{{ $pct($g['unchanged_rate']) }}</td><td class="text-right">{{ $pct($g['wrong_rate']) }}</td>
                                    <td class="text-right">{{ $pct($g['failure_rate']) }}</td><td class="text-right">{{ $ms($g['latency_p90']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endforeach

    <section class="card mb-4">
        <h2 class="font-semibold text-gray-900 mb-2">{{ __('ai_quality.weekly_title') }}</h2>
        <div class="space-y-2 sm:hidden">
            @foreach ($weeks as $w)
                <div class="rounded-lg bg-gray-50 px-3 py-2 text-sm">
                    <p class="font-medium">{{ Display::date(\Carbon\CarbonImmutable::parse($w['from'])) }} – {{ Display::date(\Carbon\CarbonImmutable::parse($w['to'])) }}</p>
                    <p class="text-gray-600">{{ __('ai_quality.row_line', ['c' => $n($w['C']), 'u' => $pct($w['unchanged_rate']), 'w' => $pct($w['wrong_rate']), 'f' => $pct($w['failure_rate'])]) }}</p>
                </div>
            @endforeach
        </div>
        <div class="overflow-x-auto hidden sm:block">
            <table class="table">
                <thead><tr><th>{{ __('ai_quality.week') }}</th><th class="text-right">C</th><th class="text-right">U</th><th class="text-right">E</th><th class="text-right">X</th><th class="text-right">F</th><th class="text-right">{{ __('ai_quality.measures.unchanged_rate') }}</th><th class="text-right">{{ __('ai_quality.measures.wrong_rate') }}</th><th class="text-right">{{ __('ai_quality.measures.failure_rate') }}</th></tr></thead>
                <tbody>
                    @foreach ($weeks as $w)
                        <tr>
                            <td class="whitespace-nowrap">{{ Display::date(\Carbon\CarbonImmutable::parse($w['from'])) }} – {{ Display::date(\Carbon\CarbonImmutable::parse($w['to'])) }}</td>
                            <td class="text-right">{{ $n($w['C']) }}</td><td class="text-right">{{ $n($w['U']) }}</td><td class="text-right">{{ $n($w['E']) }}</td>
                            <td class="text-right">{{ $n($w['X']) }}</td><td class="text-right">{{ $n($w['F']) }}</td>
                            <td class="text-right">{{ $pct($w['unchanged_rate']) }}</td><td class="text-right">{{ $pct($w['wrong_rate']) }}</td><td class="text-right">{{ $pct($w['failure_rate']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @include('ai_questions::partials.quality', ['from' => $from, 'to' => $to])

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card">
            <h2 class="font-semibold text-gray-900 mb-2">{{ __('ai_quality.retention_title') }}</h2>
            <ul class="text-sm space-y-1">
                @foreach ($m['retention'] as $r)
                    <li>{{ __('ai_quality.retention_line', ['month' => Display::digits($r['month']), 'users' => $n($r['users']), 'kept' => $n($r['kept']), 'rate' => $pct($r['rate'])]) }}</li>
                @endforeach
            </ul>
        </section>
        <section class="card">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-gray-900 mb-2">{{ __('ai_quality.verdicts_title') }}</h2>
                @allowed(\App\Modules\AiDrafts\Support\AiDraftKeys::REVIEW_UPDATE)
                <a href="{{ route('admin.ai_review.index') }}" class="btn-link text-sm">{{ __('ai_quality.pending_reviews', ['n' => $n($pending)]) }}</a>
                @endallowed
            </div>
            <ul class="text-sm space-y-1">
                @foreach ($verdicts as $verdict => $count)
                    <li>{{ __('ai_review.verdicts.'.$verdict) }}: {{ $n($count) }}</li>
                @endforeach
            </ul>
        </section>
    </div>
</x-layouts.admin>
