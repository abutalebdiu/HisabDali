{{--
    M38.06 What every driver owes and how old it is
    (/panel/driver_ledger?show=…&q=…). Cards on a phone, a table on a wide
    screen; paper and files through ReportExport. Needs $rows (DriverDues),
    $sums, $show, $words, $any, $views (driver id => state), $notes (open
    ones), $formats. Added by hand (batch 24).
--}}
@php
    use App\Modules\DriverLedger\Support\DriverDues; use App\Modules\DriverLedger\Support\DriverLedgerWords; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon;
    $ages = DriverLedgerWords::ages();
    $query = array_filter(['show' => $show === 'all' ? null : $show, 'q' => $words]);
    $day = fn (?string $d) => $d === null ? '' : Display::date(Carbon::parse($d));
    $n = 'px-2 py-1.5 text-right whitespace-nowrap';
    $late = fn (int $i) => ['text-amber-800' => $i === 2, 'text-rose-700' => $i === 3];
@endphp
<x-layouts.panel :title="__('driver_ledger.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('driver_ledger.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('driver_ledger.intro') }}</p>
    @include('daily_deposits::partials.nav', ['at' => 'ledger'])
    @if (session('report_error'))<p class="card error mb-3 !mt-0" role="alert">{{ session('report_error') }}</p>@endif

    @if ($notes->isNotEmpty())
        <section class="card mb-3 text-sm" aria-labelledby="open-notes"><h2 id="open-notes" class="font-semibold">{{ __('driver_ledger.notes.waiting') }} ({{ Display::number($notes->count()) }})</h2>
            <ul class="divide-y divide-gray-100">@foreach ($notes as $note)<li class="py-2"><a href="{{ route('panel.driver_ledger.show', $note->driver_id) }}#notes" class="font-medium hover:underline">{{ $note->driver?->displayName() }}</a> · {{ __('driver_ledger.notes.line', ['day' => Display::date($note->day)]) }}<span class="block text-gray-600">{{ \Illuminate\Support\Str::limit($note->body, 90) }}</span></li>@endforeach</ul></section>
    @endif

    @if (! $any)
        <p class="card text-gray-600">{{ __('driver_ledger.nobody') }} @allowed('transport.vehicle.driver.manage')<a href="{{ route('panel.drivers.create') }}" class="btn-link !px-0">{{ __('driver_ledger.add_driver') }}</a>@endallowed</p>
    @else
        <form method="GET" action="{{ route('panel.driver_ledger.index') }}" class="card mb-3 flex flex-wrap items-end gap-2 !p-3" role="search">
            @if ($show !== 'all')<input type="hidden" name="show" value="{{ $show }}">@endif
            <div class="min-w-0 flex-1 sm:flex-none"><label for="ledger_q" class="label">{{ __('driver_ledger.search') }}</label><input type="search" id="ledger_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div>
            <button type="submit" class="btn-secondary">{{ __('driver_ledger.find') }}</button>
            @foreach ($formats as $f)<a href="{{ route('panel.driver_ledger.index', $query + ['export' => $f]) }}" class="btn-link" @if ($f === 'pdf') target="_blank" rel="noopener" @endif>{{ __('reports.export.formats.'.$f) }}</a>@endforeach
        </form>
        <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('driver_ledger.show') }}">
            @foreach (['all', ...array_diff(DriverDues::FILTERS, ['all'])] as $key)
                <a href="{{ route('panel.driver_ledger.index', array_filter(['show' => $key === 'all' ? null : $key, 'q' => $words])) }}" @if ($show === $key) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $show === $key, 'border-gray-200 bg-white text-gray-700' => $show !== $key])>{{ __('driver_ledger.filters.'.$key) }}</a>
            @endforeach
        </nav>

        <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-5">
            <div class="card col-span-2 !p-3 sm:col-span-1"><dt class="text-gray-600">{{ __('driver_ledger.cols.due') }}</dt><dd class="text-xl font-semibold text-rose-700">{{ Money::show($sums['due']) }}</dd><dd class="text-xs text-gray-500">{{ __('driver_ledger.owing', ['count' => Display::number($sums['owing'])]) }}@if ($sums['ahead'] > 0) · {{ __('driver_ledger.ahead_sum', ['amount' => Money::show($sums['ahead'])]) }}@endif</dd></div>
            @foreach ($ages as $i => $label)<div class="card !p-3"><dt class="text-gray-600">{{ $label }}</dt><dd @class(['text-base font-semibold sm:text-lg'] + $late($i))>{{ Money::show($sums['ages'][$i]) }}</dd></div>@endforeach
        </dl>

        @if ($rows === [])<p class="card text-gray-600">{{ __('driver_ledger.nobody_so') }}</p>
        @else
            <ul class="card divide-y divide-gray-100 p-0 text-sm lg:hidden">
                @foreach ($rows as $r)
                    <li class="px-3 py-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0"><a href="{{ route('panel.driver_ledger.show', $r['driver']) }}" class="font-medium hover:underline">{{ $r['name'] }}</a> @include('driver_ledger::partials.chip', ['state' => $views[$r['driver']] ?? null])
                                <p class="text-xs text-gray-600">{{ $r['vehicle'] }}@if ($r['left']) ({{ __('driver_ledger.left_job') }})@endif</p></div>
                            <div class="shrink-0 text-right">@include('daily_deposits::partials.owed', ['paisa' => $r['due']])</div>
                        </div>
                        @if ($r['due'] > 0)<p class="mt-1 text-xs text-gray-700">@foreach ($r['ages'] as $i => $paisa)@if ($paisa > 0)<span @class(['mr-2 inline-block'] + $late($i))>{{ $ages[$i] }}: {{ Money::show($paisa) }}</span>@endif @endforeach</p>@endif
                        <p class="mt-1 text-xs text-gray-600">{{ $r['last_day'] === null ? __('driver_ledger.never') : __('driver_ledger.last_line', ['day' => $day($r['last_day']), 'amount' => Money::show($r['last'])]) }}@if ($r['days'] > 0) · {{ __('driver_ledger.full_line', ['share' => DriverLedgerWords::share($r)]) }}@endif</p>
                    </li>
                @endforeach
            </ul>
            <div class="card hidden overflow-x-auto p-0 text-sm lg:block">
                <table class="w-full border-collapse text-left">
                    <thead><tr class="border-b border-gray-300 align-bottom"><th class="px-2 py-1.5">{{ __('driver_ledger.cols.name') }}</th><th class="{{ $n }}">{{ __('driver_ledger.cols.due') }}</th>@foreach ($ages as $label)<th class="{{ $n }}">{{ $label }}</th>@endforeach<th class="px-2 py-1.5">{{ __('driver_ledger.cols.last_day') }}</th><th class="px-2 py-1.5">{{ __('driver_ledger.cols.full') }}</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $r)
                            <tr class="border-b border-gray-100 align-top">
                                <td class="px-2 py-1.5"><a href="{{ route('panel.driver_ledger.show', $r['driver']) }}" class="font-medium hover:underline">{{ $r['name'] }}</a> @include('driver_ledger::partials.chip', ['state' => $views[$r['driver']] ?? null])<p class="text-xs text-gray-600">{{ $r['vehicle'] }}@if ($r['left']) ({{ __('driver_ledger.left_job') }})@endif</p></td>
                                <td class="{{ $n }}">@include('daily_deposits::partials.owed', ['paisa' => $r['due']])</td>
                                @foreach ($r['ages'] as $i => $paisa)<td class="{{ $n }}">@if ($paisa > 0)<span @class($late($i))>{{ Money::show($paisa) }}</span>@endif</td>@endforeach
                                <td class="px-2 py-1.5">@if ($r['last_day'] === null)<span class="text-gray-500">{{ __('driver_ledger.never') }}</span>@else{{ $day($r['last_day']) }}<span class="block text-xs text-gray-600">{{ Money::show($r['last']) }}</span>@endif</td>
                                <td class="px-2 py-1.5">{{ DriverLedgerWords::share($r) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="help">{{ __('driver_ledger.ages_help') }} {{ __('driver_ledger.full_help') }}</p>
        @endif
    @endif
</x-layouts.panel>
