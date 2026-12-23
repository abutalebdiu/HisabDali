{{--
    M13.20 One fiscal year (/panel/year_close/2026-07-01): the result, what
    goes to the capital, the checks and the form that closes it, or how to
    open it again; then entries that came late. Added by hand (batch 21).
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Access\Access;
    use App\Support\Display;
    use Illuminate\Support\Carbon;
    $day = fn ($d) => Display::date(Carbon::parse($d));
    $profit = $totals['profit'];
    $open = fn (?array $link) => $link !== null && Route::has($link['route']) && Access::allows($link['key']) ? route($link['route'], $link['params']) : null;
@endphp
<x-layouts.panel :title="__('year_close.year', ['year' => Display::digits($year['name'])])">
    <a href="{{ route('panel.year_close.index') }}" class="btn-link !px-0 text-sm">← {{ __('year_close.back') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-start justify-between gap-2">
        <div>
            <h1 class="text-xl font-semibold sm:text-2xl">{{ __('year_close.year', ['year' => Display::digits($year['name'])]) }}</h1>
            <p class="text-sm text-gray-600">{{ __('year_close.range', ['from' => $day($year['starts_on']), 'to' => $day($year['ends_on'])]) }}</p>
        </div>
        @include('year_close::year_close._state', ['state' => $close ? 'closed' : (! $over ? 'running' : ($empty ? 'empty' : 'open'))])
    </div>
    @error('year')<p class="alert-error" role="alert">{{ $message }}</p>@enderror

    @if ($close)
        <p class="card mb-4 text-sm">{{ $close->closer ? __('year_close.closed_by', ['date' => $day($close->closed_at->timezone('Asia/Dhaka')), 'name' => $close->closer->name]) : __('year_close.closed_on', ['date' => $day($close->closed_at->timezone('Asia/Dhaka'))]) }}
            @if (filled($close->note))<br>{{ __('year_close.history.note', ['note' => $close->note]) }}@endif</p>
    @elseif (! $over)
        <p class="card mb-4 text-sm text-gray-700">{{ __('year_close.result.running', ['date' => $day($year['ends_on'])]) }}</p>
    @elseif ($empty)
        <p class="card mb-4 text-sm text-gray-700">{{ __('year_close.result.empty') }}</p>
    @endif

    <section class="card mb-4" aria-labelledby="result-title">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="result-title" class="font-semibold">{{ __('year_close.result.title') }}</h2>
            @allowed('core.ledger.profit.view')<a class="btn-link text-sm" href="{{ route('panel.profit_loss.index', ['period' => 'custom', 'from' => $year['starts_on'], 'to' => $over ? $year['ends_on'] : \App\Modules\Ledger\Support\LedgerReport::today()]) }}">{{ __('year_close.result.report') }}</a>@endallowed
        </div>
        <div class="mt-2 grid gap-4 sm:grid-cols-2">
            @foreach (['income' => $income['lines'], 'expense' => $costs] as $side => $lines)
                <div>
                    <p class="flex justify-between gap-3 border-b border-gray-200 pb-1 text-sm font-semibold"><span>{{ __('year_close.result.'.$side) }}</span><span class="whitespace-nowrap">{{ Money::signed($totals[$side]) }}</span></p>
                    @if ($lines === [])<p class="py-1 text-sm text-gray-500">{{ __('year_close.result.no_lines') }}</p>
                    @else<ul class="text-sm">@foreach ($lines as $line)<li class="flex justify-between gap-3 py-1"><span class="min-w-0">{{ $line['name'] }}</span><span class="whitespace-nowrap">{{ Money::signed($line['amount']) }}</span></li>@endforeach</ul>@endif
                </div>
            @endforeach
        </div>
        <p class="mt-2 border-t border-gray-200 pt-2 text-base">@include('year_close::year_close._profit', ['paisa' => $profit])</p>
    </section>

    @if ($over && ! $empty)
        <section class="card mb-4" aria-labelledby="capital-title">
            <h2 id="capital-title" class="font-semibold">{{ __('year_close.capital_box.title'.($close ? '_closed' : '')) }}</h2>
            <dl class="mt-1 max-w-md text-sm">
                <div class="flex justify-between gap-3 py-1"><dt>{{ __('year_close.capital_box.before') }}</dt><dd class="whitespace-nowrap">{{ Money::signed($capital['before']) }}</dd></div>
                <div class="flex justify-between gap-3 py-1"><dt>{{ __('year_close.capital_box.'.($profit < 0 ? 'loss' : 'profit')) }}</dt><dd class="whitespace-nowrap">{{ Money::signed($profit) }}</dd></div>
                <div class="flex justify-between gap-3 border-t border-gray-200 py-1 font-semibold"><dt>{{ __('year_close.capital_box.after') }}</dt><dd class="whitespace-nowrap">{{ Money::signed($capital['after']) }}</dd></div>
            </dl>
            @if (! $close && $result['lines'] === [])<p class="mt-1 text-sm text-gray-600">{{ __('year_close.capital_box.zero') }}</p>@endif
            <p class="mt-1 text-sm text-gray-600">{{ __('year_close.capital_box.drawings', ['amount' => Money::signed($capital['drawings'])]) }}</p>
            <p class="mt-1 flex flex-wrap gap-x-4 text-sm">
                <a class="btn-link !px-0" href="{{ route('panel.year_close.opening', $year['starts_on']) }}">{{ __('year_close.opening.link') }}</a>
                @if ($close?->entry_id)@allowed('core.ledger.account.view')<a class="btn-link !px-0" href="{{ route('panel.journal.show', $close->entry_id) }}">{{ __('year_close.capital_box.entry') }}</a>@endallowed @endif
            </p>
        </section>
    @endif

    @if ($checks && ! $empty)
        <section class="card mb-4" aria-labelledby="must-title">
            <h2 id="must-title" class="font-semibold">{{ __('year_close.must.title') }}</h2>
            <ul class="mt-1 text-sm">
                @foreach ($checks['must'] as $check)
                    <li class="flex items-start gap-2 py-1">
                        <span aria-hidden="true" @class(['font-bold', 'text-emerald-700' => $check['ok'], 'text-red-700' => ! $check['ok']])>{{ $check['ok'] ? '✓' : '✗' }}</span>
                        <span @class(['text-red-800' => ! $check['ok']])>{{ $check['text'] }}@if ($check['names'] !== []) <span class="block text-xs text-gray-600">{{ implode(', ', $check['names']) }}</span>@endif
                            @if ($url = $open($check['link'])) <a href="{{ $url }}" class="btn-link !px-0">{{ __('year_close.go') }}</a>@endif</span>
                    </li>
                @endforeach
            </ul>
        </section>

        <section id="close" class="card mb-4" aria-labelledby="close-title">
            <form method="POST" action="{{ route('panel.year_close.close', $year['starts_on']) }}">
                @csrf
                <h2 class="font-semibold">{{ __('year_close.look_title') }}</h2>
                @if ($checks['look'] === [])<p class="mt-1 text-sm text-gray-600">{{ __('year_close.look_none') }}</p>
                @else
                    <p class="mt-1 text-sm text-gray-600">{{ __('year_close.look_help') }}</p>
                    <ul class="mt-1 text-sm">
                        @foreach ($checks['look'] as $key => $check)
                            <li class="border-t border-gray-100 py-2 first:border-t-0">
                                <span class="flex flex-wrap items-start justify-between gap-2">
                                    <span class="min-w-0 text-amber-900">{{ $check['text'] }}@if ($check['names'] !== [])<span class="block text-xs text-gray-600">{{ implode(', ', $check['names']) }}@if ($check['count'] > count($check['names'])) …@endif</span>@endif</span>
                                    @if ($url = $open($check['link']))<a href="{{ $url }}" class="btn-link !px-0 shrink-0">{{ __('year_close.go') }}</a>@endif
                                </span>
                                @if ($can && $checks['ready'])
                                    <label class="mt-1 inline-flex items-center gap-2"><input type="checkbox" name="seen[]" value="{{ $key }}" class="h-4 w-4 rounded border-gray-300 text-emerald-600" @checked(in_array($key, (array) old('seen', []), true))> {{ __('year_close.seen') }}</label>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @error('seen')<p class="error" role="alert">{{ $message }}</p>@enderror

                <h2 id="close-title" class="mt-4 border-t border-gray-200 pt-3 font-semibold">{{ __('year_close.close.title') }}</h2>
                @if (! $can)
                    <p class="mt-1 text-sm text-gray-600">{{ __('year_close.close.no_permission') }}</p>
                @elseif (! $checks['ready'])
                    <p class="mt-1 text-sm text-gray-600">{{ __('year_close.close.not_yet') }}</p>
                @else
                    <p class="mt-1 text-sm text-gray-600">{{ __('year_close.close.help', ['date' => $day($year['ends_on'])]) }}</p>
                    <input type="hidden" name="profit" value="{{ $result['profit'] }}">
                    <div class="mt-3 max-w-xl"><label for="note" class="label">{{ __('year_close.fields.note') }}</label><input type="text" id="note" name="note" value="{{ old('note') }}" maxlength="250" class="input">@error('note')<p class="error">{{ $message }}</p>@enderror</div>
                    <label class="mt-3 flex items-start gap-2 text-sm"><input type="checkbox" name="sure" value="1" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-emerald-600" required> <span>{{ __('year_close.close.sure', ['date' => $day($year['ends_on'])]) }}</span></label>
                    @error('sure')<p class="error" role="alert">{{ $message }}</p>@enderror
                    @error('profit')<p class="error" role="alert">{{ $message }}</p>@enderror
                    <button type="submit" class="btn-primary mt-3">{{ __('year_close.close.button', ['year' => Display::digits($year['name'])]) }}</button>
                @endif
            </form>
        </section>
    @endif

    @if ($close && Access::allows('core.ledger.year.reopen'))
        <section id="reopen" class="card mb-4" aria-labelledby="reopen-title">
            <h2 id="reopen-title" class="font-semibold">{{ __('year_close.reopen.title') }}</h2>
            @if ($mayReopen)
                <p class="mt-1 text-sm text-gray-600">{{ __('year_close.reopen.help') }}</p>
                <form method="POST" action="{{ route('panel.year_close.reopen', $year['starts_on']) }}" class="mt-2 max-w-xl">
                    @csrf
                    <label for="reason" class="label">{{ __('year_close.fields.reason') }}</label>
                    <textarea id="reason" name="reason" rows="2" class="input" required>{{ old('reason') }}</textarea>
                    @error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror
                    <button type="submit" class="btn-danger mt-2">{{ __('year_close.reopen.button') }}</button>
                </form>
            @else
                <p class="mt-1 text-sm text-gray-600">{{ __('year_close.reopen.latest') }}</p>
            @endif
        </section>
    @endif

    @if ($close || $lateCounts['all'] > 0)
        <section id="late" class="card mb-4" aria-labelledby="late-title">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="late-title" class="font-semibold">{{ __('year_close.late.title') }}</h2>
                @if ($lateCounts['unseen'] > 0)<span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-900">{{ __('year_close.late.unseen', ['count' => Display::number($lateCounts['unseen'])]) }}</span>@endif
            </div>
            @if ($late->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('year_close.late.none') }}</p>
            @else
                <p class="mt-1 text-sm text-gray-600">{{ __('year_close.late.help') }}</p>
                <ul class="mt-1 text-sm">
                    @foreach ($late as $e)
                        <li class="flex flex-wrap items-start justify-between gap-2 border-t border-gray-100 py-2 first:border-t-0">
                            <span class="min-w-0">
                                <a class="btn-link !px-0" href="{{ $e->voucher_id ? route('panel.vouchers.show', $e->voucher_id) : route('panel.journal.show', $e->id) }}">{{ $e->label ?? __('year_close.late.entry') }} {{ $e->number }}</a>
                                @if ($e->entry_kind === 'reversal')<span class="text-red-700">({{ __('year_close.late.reversal') }})</span>@endif
                                <b class="whitespace-nowrap">{{ Money::show((int) $e->total) }}</b>
                                <span class="block text-gray-600">{{ __('year_close.late.written', ['date' => $day($e->written)]) }} · {{ __('year_close.late.posted', ['date' => $day($e->entry_date)]) }}@if ($e->by_name) · {{ __('year_close.late.by', ['name' => $e->by_name]) }}@endif</span>
                                @if ($e->seen_at)<span class="block text-xs text-gray-500">{{ $e->seen_name ? __('year_close.late.seen_by', ['name' => $e->seen_name, 'date' => $day(Carbon::parse($e->seen_at)->timezone('Asia/Dhaka'))]) : __('year_close.late.seen_on', ['date' => $day(Carbon::parse($e->seen_at)->timezone('Asia/Dhaka'))]) }}</span>@endif
                            </span>
                            @if (! $e->seen_at)
                                @allowed('core.ledger.year.close')
                                    <form method="POST" action="{{ route('panel.year_close.seen', $year['starts_on']) }}">@csrf<input type="hidden" name="entry" value="{{ $e->id }}"><button type="submit" class="btn-secondary">{{ __('year_close.seen') }}</button></form>
                                @endallowed
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="mt-3">{{ $late->links() }}</div>
                @if ($lateCounts['unseen'] > 1)
                    @allowed('core.ledger.year.close')
                        <form method="POST" action="{{ route('panel.year_close.seen', $year['starts_on']) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ __('year_close.late.all') }}</button></form>
                    @endallowed
                @endif
            @endif
        </section>
    @endif

    @if ($history->isNotEmpty())
        <section class="card mb-4" aria-labelledby="history-title">
            <h2 id="history-title" class="mb-1 font-semibold">{{ __('year_close.history.title') }}</h2>
            <ul>@foreach ($history as $row)@include('year_close::year_close._history')@endforeach</ul>
        </section>
    @endif
</x-layouts.panel>
