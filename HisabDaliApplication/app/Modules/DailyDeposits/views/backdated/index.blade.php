{{-- M38.05 What was written later than its day (/panel/daily_backdated?from=…&to=…&by=…): sums by kind, the list, print. Needs $from, $to, $today, $by, $people, $rows (pages), $sums, $names. Added by hand (batch 22). --}}
@php use App\Modules\DailyDeposits\Support\DailySettings; use App\Modules\Ledger\Support\Money; use App\Support\Access\CurrentBusiness; use App\Support\Display; $until = (int) DailySettings::of(CurrentBusiness::get())['late_until']; @endphp
<x-layouts.panel :title="__('daily_backdated.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('daily_backdated.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('daily_backdated.intro') }}@if ($until > 0) {{ __('daily_backdated.grace', ['hour' => Display::number($until)]) }}@endif</p>
    @include('daily_deposits::partials.nav', ['at' => 'backdated'])

    <form method="GET" action="{{ route('panel.daily_backdated.index') }}" class="card mb-3 grid gap-2 !p-3 sm:grid-cols-5 sm:items-end">
        <div><label for="late_from" class="label">{{ __('daily_backdated.from') }}</label><input type="date" id="late_from" name="from" value="{{ $from }}" max="{{ $today }}" class="input"></div>
        <div><label for="late_to" class="label">{{ __('daily_backdated.to') }}</label><input type="date" id="late_to" name="to" value="{{ $to }}" max="{{ $today }}" class="input"></div>
        <div><label for="late_by" class="label">{{ __('daily_backdated.by') }}</label><select id="late_by" name="by" class="input"><option value="">{{ __('daily_backdated.everybody') }}</option>@foreach ($people as $id => $name)<option value="{{ $id }}" @selected($id === $by)>{{ $name }}</option>@endforeach</select></div>
        <button type="submit" class="btn-secondary">{{ __('daily_backdated.show') }}</button>
        <a href="{{ route('panel.daily_backdated.index', array_filter(['from' => $from, 'to' => $to, 'by' => $by, 'print' => 1])) }}" class="btn-link" target="_blank" rel="noopener">{{ __('daily_backdated.print') }}</a>
    </form>

    @if ($sums === [])<p class="card text-gray-600">{{ __('daily_backdated.none') }}</p>
    @else
        <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
            @foreach ($sums as $kind => $s)<div class="card !p-3"><dt class="text-gray-600">{{ __('daily_backdated.kinds.'.$kind) }}</dt><dd class="font-semibold">{{ Money::show($s['paisa']) }} <span class="text-xs font-normal text-gray-500">({{ __('daily_backdated.count', ['count' => Display::number($s['count'])]) }})</span></dd></div>@endforeach
        </dl>
        <div class="card overflow-x-auto p-0 text-sm">@include('daily_deposits::backdated._table', ['links' => true])</div>
        <div class="mt-3">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
