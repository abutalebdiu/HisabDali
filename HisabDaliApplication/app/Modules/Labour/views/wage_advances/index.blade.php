{{--
    M07.03 "বাকি ও অগ্রিম" (PG-A27, FR-M07.03-08): who is owed wages and who
    holds an advance, with the oldest open day of each; what was written in a
    time; print and CSV. Written by hand (batch 50): there is no table of its
    own, all of it is read from the books.
--}}
@php
    use App\Modules\Labour\Support\LabourSettings;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $keep = fn (array $change = []) => array_filter(array_replace(['from' => $from, 'to' => $to, 'state' => $state, 'q' => $search ?: null], $change));
    $day = fn (?string $d) => $d === null ? '' : Display::date(\Illuminate\Support\Carbon::parse($d));
    $old = fn (?int $days, string $key) => $days !== null && $days > (int) LabourSettings::get($key);
    $month = \Illuminate\Support\Carbon::parse($today)->startOfMonth()->toDateString();
@endphp

<x-layouts.panel :title="__('wage_advances.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('wage_advances.title') }}</h1>
        <div class="flex flex-wrap gap-2">
            @allowed('agri.labor.advance.create')<a href="{{ route('panel.wage_advances.create') }}" class="btn-primary">@include('site.partials.icon', ['name' => 'cash', 'class' => 'h-4 w-4']) {{ __('wage_advances.give') }}</a>@endallowed
            @allowed('agri.labor.wage.export')
            <a href="{{ route('panel.wage_advances.paper', $keep()) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('wage_advances.print') }}</a>
            <a href="{{ route('panel.wage_advances.csv', $keep()) }}" class="btn-secondary">{{ __('wage_advances.csv') }}</a>
            @endallowed
        </div>
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('wage_advances.intro') }}</p>

    <div class="grid grid-cols-2 gap-3 mb-4 max-w-2xl">
        <div class="card !p-4"><p class="text-xs text-gray-500">{{ __('wage_advances.total_owed') }}</p><p class="text-lg sm:text-xl font-semibold text-rose-700">{{ Money::show($totals['owed']) }}</p></div>
        <div class="card !p-4"><p class="text-xs text-gray-500">{{ __('wage_advances.total_advance') }}</p><p class="text-lg sm:text-xl font-semibold text-emerald-700">{{ Money::show($totals['advance']) }}</p></div>
    </div>

    <div class="flex flex-wrap gap-1 rounded-xl bg-white border border-gray-200 p-1 w-fit mb-3">
        @foreach ([null, ...\App\Modules\Labour\Support\WageDues::STATES] as $one)
            <a href="{{ route('panel.wage_advances.index', $keep(['state' => $one])) }}" @class(['px-3 py-1 rounded-lg text-sm whitespace-nowrap', 'bg-gray-900 text-white' => $state === $one, 'text-gray-700 hover:bg-gray-100' => $state !== $one])>{{ __('wage_advances.states.'.($one ?? 'all')) }}</a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('panel.wage_advances.index') }}" class="card !p-3 mb-4 flex flex-wrap items-end gap-2" role="search">
        @if ($state)<input type="hidden" name="state" value="{{ $state }}">@endif
        <div class="min-w-0 flex-1 basis-40"><label for="q" class="label">{{ __('wage_advances.fields.party_id') }}</label><input type="search" id="q" name="q" value="{{ $search }}" class="input w-full"></div>
        <div><label for="from" class="label">{{ __('attendance.from') }}</label><input type="date" id="from" name="from" value="{{ $from }}" class="input"></div>
        <div><label for="to" class="label">{{ __('attendance.to') }}</label><input type="date" id="to" name="to" value="{{ $to }}" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('attendance.apply') }}</button>
        <p class="w-full text-xs text-gray-600">{{ __('wage_advances.period_help') }}
            <a href="{{ route('panel.wage_advances.index', $keep(['from' => $month, 'to' => $today])) }}" class="underline">{{ __('wage_advances.this_month') }}</a> ·
            <a href="{{ route('panel.wage_advances.index', $keep(['from' => $fiscal, 'to' => $today])) }}" class="underline">{{ __('wage_advances.this_year') }}</a></p>
    </form>

    @if ($rows->isEmpty())
        <div class="card text-center py-10 text-gray-600">
            <p>{{ $all->isEmpty() ? __('wage_advances.empty') : __('ui.no_match') }}</p>
            @if ($all->isNotEmpty())<a href="{{ route('panel.wage_advances.index') }}" class="btn-link mt-2 inline-block">{{ __('ui.clear') }}</a>@endif
        </div>
    @else
        <ul class="space-y-3">
            @foreach ($page as $r)
                @php $w = $r['worker']; $party = (string) $w->party_id; $staff = isset($employees[$party]); @endphp
                <li class="card !p-4">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <p class="min-w-0"><a href="{{ route('panel.workers.show', $w) }}" class="font-medium text-emerald-700 hover:underline">{{ $w->name() }}</a>
                            @if ($w->isArchived())<span class="ml-1 rounded-full bg-gray-200 text-gray-700 px-2 py-0.5 text-xs">{{ __('workers.left_badge') }}</span>@endif</p>
                        @include('labour::workers._balance', ['balance' => $r['net']])
                    </div>
                    <dl class="mt-2 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2">
                        <div><dt class="inline text-gray-500">{{ __('wage_advances.columns.owed') }}:</dt> <dd class="inline font-medium">{{ Money::show($r['owed']) }}</dd>
                            @if ($r['oldest'])<span @class(['block text-xs', 'text-gray-500' => ! $old($r['oldest_days'], 'dues_old_days'), 'font-medium text-rose-700' => $old($r['oldest_days'], 'dues_old_days')])>{{ __($old($r['oldest_days'], 'dues_old_days') ? 'wage_advances.oldest_late' : 'wage_advances.oldest', ['date' => $day($r['oldest']), 'days' => Display::number($r['oldest_days'])]) }}</span>@endif</div>
                        <div><dt class="inline text-gray-500">{{ __('wage_advances.columns.advance') }}:</dt> <dd class="inline font-medium">{{ Money::show($r['advance']) }}</dd>
                            @if ($r['since'])<span @class(['block text-xs', 'text-gray-500' => ! $old($r['since_days'], 'advance_old_days'), 'font-medium text-amber-800' => $old($r['since_days'], 'advance_old_days')])>{{ $old($r['since_days'], 'advance_old_days') ? __('wage_advances.old', ['name' => $w->name(), 'days' => Display::number($r['since_days'])]) : __('wage_advances.since', ['date' => $day($r['since'])]) }}</span>@endif</div>
                        <div class="text-xs text-gray-500 sm:col-span-2">{{ __('wage_advances.in_time', ['billed' => Money::show($r['billed']), 'paid' => Money::show($r['paid']), 'given' => Money::show($r['given']), 'back' => Money::show($r['back'])]) }}</div>
                    </dl>
                    <div class="mt-2 flex flex-wrap gap-2 text-sm">
                        @allowed('agri.labor.wage.pay')
                            @if ($r['owed'] > 0)<a href="{{ route('panel.wage_payments.create', ['worker' => $party]) }}" class="btn-secondary !py-1">{{ __('wage_advances.pay') }}</a>@endif
                            @if ($r['owed'] > 0 && $r['since'] && ! $staff)<a href="{{ route('panel.wage_advances.settle', $w) }}" class="btn-secondary !py-1">{{ __('wage_advances.settle') }}</a>@endif
                        @endallowed
                        @allowed('agri.labor.advance.create')
                            @if (! $staff && ! $w->isArchived())<a href="{{ route('panel.wage_advances.create', ['worker' => $party]) }}" class="btn-secondary !py-1">{{ __('wage_advances.give') }}</a>@endif
                            @if (! $staff && $r['since'])<a href="{{ route('panel.wage_advances.back', ['worker' => $party]) }}" class="btn-secondary !py-1">{{ __('wage_advances.take_back') }}</a>@endif
                        @endallowed
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $page->links() }}</div>
    @endif
</x-layouts.panel>
