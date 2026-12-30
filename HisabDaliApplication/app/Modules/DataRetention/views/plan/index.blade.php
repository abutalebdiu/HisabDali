{{-- M26.06 The plan of the nightly job: the switch, table by table what is kept how long, closed businesses, the runs. Written by hand (batch 49). --}}
@use('App\Support\Display')
@php
    $at = fn ($time) => $time === null ? '—' : Display::digits($time->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
    $n = fn ($value) => $value === null ? '—' : Display::number($value);
    $w = fn (string $key, array $values = []) => __('retention_plan.'.$key, $values);
    $isReal = $mode['mode'] === 'real';
    $soon = $n((int) \App\Modules\DataRetention\Support\RetentionSettings::get('soon_days'));
@endphp
<x-layouts.admin :title="$w('title')">
    <a href="{{ route('admin.data_retention.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('data_retention.title') }}</a>
    <h1 class="mt-2 mb-1 text-xl sm:text-2xl font-semibold">{{ $w('title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>

    <section class="mb-4 grid gap-4 lg:grid-cols-2">
        <div @class(['card space-y-2', 'ring-2 ring-rose-300' => $isReal])>
            <p class="font-semibold">{{ $w('mode.'.$mode['mode']) }}</p>
            @if ($mode['at'])<p class="text-sm text-gray-600">{{ $w('mode_by', ['date' => $at(\Carbon\CarbonImmutable::parse($mode['at'])), 'name' => $mode['by_name'] ?? '—']) }}. {{ $w('mode_reason', ['reason' => $mode['reason'] ?? '—']) }}</p>@endif
            <p class="text-sm text-gray-600">{{ $last ? $w('last', ['date' => $at($last->started_at)]) : $w('never') }}</p>
            @if ($last)<p class="text-sm">{{ $w('due_total', ['n' => $n($due)]) }}</p>@endif
            @if ($real)<p class="text-sm text-gray-600">{{ $w('last_real', ['date' => $at($real->started_at), 'n' => $n($real->removed)]) }}</p>@endif
            <p class="text-sm">@allowed('admin.settings.update')<a href="{{ route('admin.data_holds.index') }}" class="text-indigo-700 hover:underline">{{ $w('holds', ['n' => $n($holds)]) }}</a>@else{{ $w('holds', ['n' => $n($holds)]) }}@endallowed @if ($late > 0)<span class="text-amber-800">{{ $w('holds_late', ['n' => $n($late)]) }}</span>@endif</p>
            @if ($unsure > 0)<p class="text-sm text-rose-700">{{ $w('unsure', ['n' => $n($unsure)]) }}</p>@endif
            @allowed('admin.settings.update')
            <form method="POST" action="{{ route('admin.data_retention.count') }}" class="flex flex-wrap items-center gap-2 pt-1">@csrf
                <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $w('count_now') }}</button><span class="text-xs text-gray-500">{{ $w('count_help') }}</span>
            </form>
            @endallowed
        </div>

        @allowed('admin.settings.update')
        <form method="POST" action="{{ route('admin.data_retention.mode') }}" class="card space-y-3" novalidate>
            @csrf
            <h2 class="font-semibold">{{ $w($isReal ? 'switch_off' : 'switch_on') }}</h2>
            <p class="text-sm text-gray-600">{{ $w($isReal ? 'switch_off_help' : 'switch_on_help') }}</p>
            @unless ($isReal)<p class="text-sm text-gray-600">{{ $w('switch_on_needs', ['days' => $n((int) \App\Modules\DataRetention\Support\RetentionSettings::get('list_days'))]) }}</p>@endunless
            @if ($isReal || $last)
                <input type="hidden" name="mode" value="{{ $isReal ? 'rehearsal' : 'real' }}">
                @unless ($isReal)
                    <input type="hidden" name="run" value="{{ $last->id }}">
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="seen" value="1" class="mt-1 h-4 w-4 rounded border-gray-300"> <span>{{ $w('seen', ['n' => $n($due)]) }}</span></label>
                    @error('seen')<p class="error">{{ $message }}</p>@enderror
                @endunless
                <x-form.text name="reason" :label="__('data_retention.fields.reason')" required maxlength="250" />
                <x-form.text name="code" :label="__('system_health.restore.code')" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required />
                <button type="submit" @class(['btn-secondary' => $isReal, 'btn-primary !bg-rose-600 hover:!bg-rose-700' => ! $isReal])>{{ $w($isReal ? 'switch_off' : 'switch_on') }}</button>
            @endif
        </form>
        @endallowed
    </section>

    <p class="mb-1 max-w-3xl text-sm text-gray-600">{{ $w('other_jobs') }}</p>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ $w('account_note') }} {{ $w('logs_note') }}</p>

    @foreach ($classes as $c)
        <section class="card mb-4">
            <h2 class="font-semibold"><a href="{{ route('admin.data_retention.show', $c['class']) }}" class="text-indigo-700 hover:underline">{{ $c['class']->label() }}</a> <span class="text-sm font-normal text-gray-500">{{ $c['class']->retentionText() }} · {{ __('data_retention.options.end_action.'.$c['class']->end_action) }}</span></h2>
            @if ($c['waits'])<p class="text-sm text-amber-800">{{ $w('waits') }}</p>@endif
            @if ($c['class']->key === 'closed_business')<p class="mt-1 text-sm text-gray-600">{{ $w('closed.not_built') }}</p>@endif

            @if ($c['rows'] !== [])
                <div class="mt-2 overflow-x-auto">
                    <table class="table text-sm">
                        <thead><tr><th>{{ $w('columns.table') }}</th><th>{{ $w('columns.keeps') }}</th><th>{{ $w('columns.then') }}</th><th>{{ $w('columns.by') }}</th><th class="text-right">{{ $w('columns.due') }}</th><th>{{ $w('columns.oldest') }}</th><th class="text-right">{{ $w('columns.soon', ['days' => $soon]) }}</th><th class="text-right">{{ $w('columns.held') }}</th></tr></thead>
                        <tbody>
                            @foreach ($c['rows'] as $row)
                                @php([$k, $f] = [$row['keeper'], $row['found']])
                                <tr>
                                    <td class="font-mono text-xs">{{ $k->table }}</td>
                                    @if (in_array($k->kind, ['night', 'job'], true))
                                        <td>{{ $row['keeps']['text'] }}@if ($row['keeps']['shorter'])<span class="block text-xs text-amber-800">{{ $w('shorter', ['own' => $row['keeps']['shorter']]) }}</span>@endif</td>
                                        <td>{{ $w('then.'.$k->what) }}</td>
                                        <td>{{ $w('by.'.$k->kind, ['job' => $k->by]) }}</td>
                                        <td class="text-right">{{ $n($f?->due) }}</td>
                                        <td class="whitespace-nowrap">{{ $f?->oldest ? Display::date($f->oldest) : '—' }}</td>
                                        <td class="text-right">{{ $n($f?->soon) }}</td>
                                        <td class="text-right">{{ $n($f?->held) }}</td>
                                    @elseif ($k->kind === 'with')
                                        <td colspan="7" class="text-gray-600">{{ $w('by.with', ['table' => $k->by]) }}</td>
                                    @elseif (in_array($k->kind, ['record', 'law'], true))
                                        <td colspan="7" class="text-gray-600">{{ $w('then.stays') }}: {{ $w('reasons.'.$k->by) }}</td>
                                    @else
                                        <td colspan="7" @class(['text-rose-700' => $k->kind === 'unknown', 'text-gray-600' => $k->kind !== 'unknown'])>{{ $w('kinds.'.$k->kind) }}@if ($f?->oldest) {{ $w('columns.oldest') }}: {{ Display::date($f->oldest) }}@endif</td>
                                    @endif
                                </tr>
                                @if ($f?->error)<tr><td colspan="8" class="text-rose-700">{{ $w('error', ['error' => $f->error]) }}</td></tr>@endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($c['rest'] > 0)
                <p class="mt-2 text-sm text-gray-600">{{ $w('rest', ['n' => $n($c['rest']), 'reason' => $w('reasons.'.$c['whole'][1])]) }}@if ($c['class']->retention_months !== null && $c['class']->end_action !== 'keep_for_law') <span class="text-amber-800">{{ $w('rest_months') }}</span>@endif</p>
            @endif
        </section>
    @endforeach

    <section class="card mb-4">
        <h2 class="font-semibold">{{ $w('closed.title') }}</h2>
        <p class="text-sm text-gray-600">{{ $w('closed.not_built') }}</p>
        @if ($closed['rows'] === [])
            <p class="mt-1 text-sm">{{ $w('closed.none', ['n' => $n($closed['closed'])]) }}</p>
        @else
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach ($closed['rows'] as $b)<li class="py-2">{{ $b->name }} <span class="font-mono text-xs text-gray-500">{{ $b->id }}</span><span class="block text-gray-600">{{ $w('closed.last') }}: {{ Display::date(\Carbon\CarbonImmutable::parse($b->last_on)) }} · {{ $w('closed.due') }}: {{ Display::date(\Carbon\CarbonImmutable::parse($b->due_on)) }}</span></li>@endforeach
            </ul>
        @endif
    </section>

    @if ($runs->isNotEmpty())
        <section class="card overflow-x-auto">
            <h2 class="mb-2 font-semibold">{{ $w('runs.title') }}</h2>
            <table class="table text-sm">
                <thead><tr><th>{{ $w('runs.when') }}</th><th>{{ $w('runs.mode') }}</th><th class="text-right">{{ $w('runs.due') }}</th><th class="text-right">{{ $w('runs.removed') }}</th><th class="text-right">{{ $w('runs.errors') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($runs as $run)
                        <tr><td class="whitespace-nowrap">{{ $at($run->started_at) }}</td><td>{{ $w('runs.modes.'.$run->mode) }}, {{ $w('runs.states.'.$run->state) }}@if ($run->asked_by), {{ $w('runs.by_hand') }}@endif</td><td class="text-right">{{ $n($run->due) }}</td><td class="text-right">{{ $n($run->removed) }}</td><td class="text-right">{{ $n($run->errors) }}</td><td><a href="{{ route('admin.data_retention.run_csv', $run) }}" class="btn-link">{{ $w('runs.csv') }}</a></td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</x-layouts.admin>
