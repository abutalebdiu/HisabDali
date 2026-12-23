{{--
    M38.06 The whole account of one driver (/panel/driver_ledger/{driver}?from=…&to=…).
    Needs $driver, $book (DriverBook), $from, $to, $today, $now, $parts
    (Arrears), $papers, $apart (null when there is nothing or no right),
    $access (DriverViews::of), $notes, $formats. Added by hand (batch 24).
--}}
@php
    use App\Modules\DailyDeposits\Support\Arrears; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $span = ['from' => $from, 'to' => $to];
    $t = Carbon::parse($today);
    $quick = ['month' => $t->copy()->startOfMonth(), 'three' => $t->copy()->startOfMonth()->subMonthsNoOverflow(2), 'year' => $t->copy()->startOfYear()];
    $s = $book['sums'];
    $else = $s['up'] - $s['down'];
@endphp
<x-layouts.panel :title="$driver->displayName().' · '.__('driver_ledger.book')">
    <a href="{{ route('panel.driver_ledger.index') }}" class="btn-link !px-0">← {{ __('driver_ledger.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $driver->displayName() }}</h1>
    <p class="mb-3 mt-1 text-sm">{{ __('driver_ledger.now') }}: @include('daily_deposits::partials.owed', ['paisa' => $now])@if ($driver->isLeft()) · {{ __('driver_ledger.left_job') }}@endif · <a href="{{ route('panel.daily_deposits.driver', $driver) }}" class="btn-link !px-0">{{ __('driver_ledger.deposit_page') }}</a>@if (Access::allows('transport.vehicle.driver.view') && \App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M37')) · <a href="{{ route('panel.drivers.show', $driver) }}" class="btn-link !px-0">{{ __('daily_deposits.driver_page') }}</a>@endif</p>
    @if ($parts !== [])<p class="mb-3 text-sm text-gray-700">{{ Arrears::words($parts) }}</p>@endif
    @if (session('report_error'))<p class="card error mb-3 !mt-0" role="alert">{{ session('report_error') }}</p>@endif

    @includeWhen($notes->isNotEmpty(), 'driver_ledger::partials.notes')

    <form method="GET" action="{{ route('panel.driver_ledger.show', $driver) }}" class="card mb-3 flex flex-wrap items-end gap-2 !p-3">
        <div><label for="ledger_from" class="label">{{ __('driver_ledger.period.from') }}</label><input type="date" id="ledger_from" name="from" value="{{ $from }}" max="{{ $today }}" class="input"></div>
        <div><label for="ledger_to" class="label">{{ __('driver_ledger.period.to') }}</label><input type="date" id="ledger_to" name="to" value="{{ $to }}" max="{{ $today }}" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('driver_ledger.period.open') }}</button>
        @foreach ($quick as $key => $first)<a href="{{ route('panel.driver_ledger.show', [$driver, 'from' => $first->toDateString(), 'to' => $today]) }}" class="btn-link">{{ __('driver_ledger.period.'.$key) }}</a>@endforeach
    </form>

    <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('driver_ledger.sums.due') }}</dt><dd class="font-semibold">{{ Money::show($s['due']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('driver_ledger.sums.deposit') }}</dt><dd class="font-semibold text-emerald-700">{{ Money::show($s['deposit'] + $s['income']) }}</dd></div>
        @if ($s['let'] !== 0)<div class="card !p-3"><dt class="text-gray-600">{{ __('driver_ledger.sums.let') }}</dt><dd class="font-semibold text-violet-800">{{ Money::show($s['let']) }}</dd></div>@endif
        @if ($s['share'] !== 0)<div class="card !p-3"><dt class="text-gray-600">{{ __('driver_ledger.sums.share') }}</dt><dd class="font-semibold">{{ Money::show($s['share']) }}</dd></div>@endif
        @if ($else !== 0)<div class="card !p-3"><dt class="text-gray-600">{{ __('driver_ledger.sums.else') }}</dt><dd class="font-semibold">{{ Money::signed($else) }}</dd></div>@endif
    </dl>

    <div class="mb-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
        @foreach ($papers as $paper)<a href="{{ route('panel.driver_ledger.show', [$driver] + $span + ['print' => $paper]) }}" class="btn-link !px-0" target="_blank" rel="noopener">{{ __('driver_ledger.print_'.$paper) }}</a>@endforeach
        @foreach ($formats as $f)<a href="{{ route('panel.driver_ledger.show', [$driver] + $span + ['export' => $f]) }}" class="btn-link !px-0">{{ __('reports.export.formats.'.$f) }}</a>@endforeach
    </div>
    <div class="card mb-3 overflow-x-auto p-0">@include('driver_ledger::partials.statement', ['mine' => false])</div>

    @if ($apart !== null)
        <section class="card mb-3 text-sm" aria-labelledby="apart-title">
            <h2 id="apart-title" class="font-semibold">{{ __('driver_ledger.apart.title') }}</h2>
            <dl class="mt-1 space-y-1">
                @if ($apart['advance'] !== 0)<div class="flex justify-between gap-3"><dt>{{ __('driver_ledger.apart.advance') }}</dt><dd class="font-medium">{{ Money::signed($apart['advance']) }}</dd></div>@endif
                @if (($apart['wages'] ?? 0) !== 0)<div class="flex justify-between gap-3"><dt>{{ __('driver_ledger.apart.'.($apart['wages'] > 0 ? 'wages' : 'wages_over')) }}</dt><dd class="font-medium">{{ Money::show($apart['wages']) }}</dd></div>@endif
            </dl>
            @if ($apart['advance'] === 0 && ($apart['wages'] ?? 0) === 0)<p class="text-gray-600">{{ __('driver_ledger.apart.none') }}</p>@endif
            <p class="help">{{ __('driver_ledger.apart.help') }}</p>
            @if ($apart['employee'])<a href="{{ route('panel.staff_book.show', $apart['employee']) }}" class="btn-link !px-0">{{ __('driver_ledger.apart.page') }}</a>@endif
        </section>
    @endif

    @include('driver_ledger::partials.own')
</x-layouts.panel>
