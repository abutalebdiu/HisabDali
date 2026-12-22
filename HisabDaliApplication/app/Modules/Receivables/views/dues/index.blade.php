{{--
    M13.04 "পাওনা-দেনা" (PG-W17, SRS R1 Part 4b M13.04): পাবো and দেবো with
    the age split (MSG-M13.04-01, -03 to -05), group tabs, side, age and name
    filters, sort, rows with the party, group, amount, age split and oldest
    date, an archived tag (MSG-M13.04-12) and an opening tag
    (MSG-M13.04-09). A row opens the party's open items. Cards on a phone,
    a table on wider screens. Read only.

    Expects $rows (paginator of rows), $totals, $filters, $anyAtAll, $locked, $groups.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $link = fn (array $change) => route('panel.dues.index', array_filter(array_merge(request()->except('page'), $change), fn ($v) => $v !== null && $v !== ''));
    $bar = function (array $buckets, int $total) {
        return collect($buckets)->map(fn ($amount) => $total > 0 ? round($amount * 100 / $total, 1) : 0)->all();
    };
@endphp

<x-layouts.panel :title="__('dues.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('dues.title') }}</h1>
        <form method="GET" action="{{ route('panel.dues.index') }}" class="flex items-end gap-2">
            @foreach (request()->except(['as_of', 'page']) as $k => $v)
                @if (is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <div>
                <label for="as_of" class="label">{{ __('dues.as_of') }}</label>
                <input type="date" id="as_of" name="as_of" value="{{ $filters['as_of'] }}" max="{{ \App\Modules\Ledger\Support\LedgerReport::today() }}" class="input">
            </div>
            <button type="submit" class="btn-secondary">{{ __('dues.show') }}</button>
        </form>
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('dues.intro') }}</p>

    @if ($locked)
        <p class="card !p-3 mb-4 text-sm bg-gray-50">{{ __('dues.locked_date') }}</p>
    @endif

    <p class="sr-only">{{ __('dues.totals', ['receive' => Money::show($totals['receive']['amount']), 'pay' => Money::show($totals['pay']['amount'])]) }}</p>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
        @foreach (['receive' => 'emerald', 'pay' => 'rose'] as $side => $colour)
            @php $t = $totals[$side]; $pct = $bar($t['buckets'], $t['amount']); @endphp
            <a href="{{ $link(['side' => $filters['side'] === $side ? null : $side]) }}" @class(['card !p-4 block hover:border-'.$colour.'-300', 'ring-2 ring-'.$colour.'-400' => $filters['side'] === $side])>
                <span class="flex items-baseline justify-between gap-2">
                    <span class="text-sm text-gray-600">{{ __('dues.sides.'.$side) }} · {{ __('dues.parties_count', ['n' => Display::digits((string) $t['parties'])]) }}</span>
                    <span class="text-xl font-semibold text-{{ $colour }}-700">{{ Money::show($t['amount']) }}</span>
                </span>
                <span class="mt-2 flex h-2 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                    <span class="bg-{{ $colour }}-300" style="width: {{ $pct['0_30'] }}%"></span>
                    <span class="bg-{{ $colour }}-500" style="width: {{ $pct['31_90'] }}%"></span>
                    <span class="bg-{{ $colour }}-800" style="width: {{ $pct['91_plus'] }}%"></span>
                </span>
                <span class="mt-2 grid grid-cols-3 gap-1 text-xs text-gray-600">
                    @foreach ($t['buckets'] as $b => $amount)
                        <span>{{ __('dues.buckets.'.$b) }}<br><strong>{{ Money::show($amount) }}</strong></span>
                    @endforeach
                </span>
            </a>
        @endforeach
    </div>

    <nav class="flex gap-1 overflow-x-auto mb-3" aria-label="{{ __('dues.group_label') }}">
        @foreach (array_merge(['all'], $groups) as $g)
            <a href="{{ $link(['group' => $g === 'all' ? null : $g]) }}" @class(['whitespace-nowrap rounded-full px-3 py-1 text-sm border', 'bg-emerald-600 text-white border-emerald-600' => $filters['group'] === $g, 'bg-white border-gray-300' => $filters['group'] !== $g]) @if ($filters['group'] === $g) aria-current="page" @endif>{{ __('dues.groups.'.$g) }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('panel.dues.index') }}" class="card mb-4">
        <input type="hidden" name="as_of" value="{{ $filters['as_of'] }}">
        @if ($filters['group'] !== 'all')<input type="hidden" name="group" value="{{ $filters['group'] }}">@endif
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="col-span-2 sm:col-span-1">
                <label for="q" class="label">{{ __('dues.q') }}</label>
                <input type="search" id="q" name="q" value="{{ $filters['q'] }}" maxlength="50" class="input">
            </div>
            <div>
                <label for="side" class="label">{{ __('dues.side') }}</label>
                <select id="side" name="side" class="input">
                    <option value="">{{ __('dues.both') }}</option>
                    @foreach (['receive', 'pay'] as $s)
                        <option value="{{ $s }}" @selected($filters['side'] === $s)>{{ __('dues.sides.'.$s) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="bucket" class="label">{{ __('dues.bucket') }}</label>
                <select id="bucket" name="bucket" class="input">
                    <option value="">{{ __('dues.any_age') }}</option>
                    @foreach (\App\Modules\Receivables\Support\DuesBook::BUCKETS as $b)
                        <option value="{{ $b }}" @selected($filters['bucket'] === $b)>{{ __('dues.buckets.'.$b) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="sort" class="label">{{ __('dues.sort') }}</label>
                <select id="sort" name="sort" class="input">
                    @foreach ((array) \App\Modules\Receivables\Support\ReceivablesSettings::get('sorts') as $s)
                        <option value="{{ $s }}" @selected($filters['sort'] === $s)>{{ __('dues.sorts.'.$s) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="flex gap-2 mt-3">
            <button type="submit" class="btn-secondary">{{ __('dues.show') }}</button>
            @if ($filters['q'] !== '' || $filters['side'] || $filters['bucket'] || $filters['group'] !== 'all')
                <a href="{{ route('panel.dues.index', ['as_of' => $filters['as_of']]) }}" class="btn-link">{{ __('ui.clear') }}</a>
            @endif
        </div>
    </form>

    @if ($rows->isEmpty())
        <p class="card text-center py-10 text-gray-600">{{ $anyAtAll ? __('ui.no_match') : __('dues.empty') }}</p>
    @else
        <ul class="grid grid-cols-1 gap-3 sm:hidden">
            @foreach ($rows as $row)
                <li class="card !p-4">
                    <a href="{{ route('panel.dues.show', ['party' => $row['party_id'], 'as_of' => $filters['as_of']]) }}" class="block">
                        <span class="flex items-start justify-between gap-2">
                            <span class="font-medium truncate">{{ $row['party_name'] }}</span>
                            <span class="shrink-0">@include('receivables::dues._amount')</span>
                        </span>
                        <span class="block text-xs text-gray-500 mt-0.5">
                            {{ __('dues.groups.'.$row['group']) }}@if ($row['account_label']) ({{ $row['account_label'] }})@endif
                            · {{ __('dues.oldest') }} {{ Display::date($row['oldest'] ? \Illuminate\Support\Carbon::parse($row['oldest']) : null) }}
                        </span>
                        <span class="block text-xs text-gray-600 mt-1">
                            @foreach ($row['buckets'] as $b => $amount)
                                @if ($amount > 0)<span class="mr-2">{{ __('dues.buckets.'.$b) }}: {{ Money::show($amount) }}</span>@endif
                            @endforeach
                        </span>
                        @if ($row['party_archived'])<span class="mt-1 inline-block rounded-full bg-gray-200 px-2 text-xs">{{ __('dues.archived_party') }}</span>@endif
                        @if ($row['opening'])<span class="mt-1 inline-block rounded-full bg-amber-100 text-amber-800 px-2 text-xs" title="{{ __('dues.opening_age') }}">{{ __('dues.opening_tag') }}</span>@endif
                    </a>
                    <div class="mt-2">@include('receivables::dues._actions')</div>
                </li>
            @endforeach
        </ul>

        <div class="card overflow-x-auto p-0 hidden sm:block">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('dues.party') }}</th>
                        <th>{{ __('dues.group') }}</th>
                        <th class="text-right">{{ __('dues.amount') }}</th>
                        @foreach (\App\Modules\Receivables\Support\DuesBook::BUCKETS as $b)
                            <th class="text-right">{{ __('dues.buckets.'.$b) }}</th>
                        @endforeach
                        <th>{{ __('dues.oldest') }}</th>
                        <th class="text-right">{{ __('ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>
                                <a href="{{ route('panel.dues.show', ['party' => $row['party_id'], 'as_of' => $filters['as_of']]) }}" class="text-emerald-700 hover:underline">{{ $row['party_name'] }}</a>
                                @if ($row['party_archived'])<span class="ml-1 rounded-full bg-gray-200 px-2 text-xs">{{ __('dues.archived_party') }}</span>@endif
                                @if ($row['opening'])<span class="ml-1 rounded-full bg-amber-100 text-amber-800 px-2 text-xs" title="{{ __('dues.opening_age') }}">{{ __('dues.opening_tag') }}</span>@endif
                            </td>
                            <td class="text-sm">{{ __('dues.groups.'.$row['group']) }}@if ($row['account_label'])<span class="block text-xs text-gray-500">{{ $row['account_label'] }}</span>@endif</td>
                            <td class="text-right whitespace-nowrap">{{ __('dues.sides.'.$row['side']) }} @include('receivables::dues._amount')</td>
                            @foreach ($row['buckets'] as $amount)
                                <td class="text-right whitespace-nowrap text-sm">{{ $amount > 0 ? Money::show($amount) : '' }}</td>
                            @endforeach
                            <td class="whitespace-nowrap text-sm">{{ Display::date($row['oldest'] ? \Illuminate\Support\Carbon::parse($row['oldest']) : null) }}</td>
                            <td class="text-right whitespace-nowrap">@include('receivables::dues._actions')</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
