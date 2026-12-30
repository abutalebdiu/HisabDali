{{--
    M36.07 AI usage and cost (admin). Added by hand: month picker and group
    by (business, day, feature); totals (businesses using AI, drafts,
    failed, refused at a limit, tokens, cost in USD, and in taka when the
    dollar rate is set; average per draft); the platform budget bar; one
    card per row on a phone, a table on wider screens.
--}}
@php
    use App\Support\Display;

    $usd = fn (float $v, int $d = 4) => '$'.Display::number(number_format($v, $d, '.', ''));
    $bdt = fn (float $v) => $rate ? Display::money($v * $rate) : null;
    $pct = $budget ? (int) min(100, floor($spent * 100 / $budget)) : 0;
@endphp

<x-layouts.admin :title="__('ai_usage.admin_title')">
    @include('ai::partials.nav', ['current' => 'ai_usage'])

    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('ai_usage.admin_title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-3xl">{{ __('ai_usage.admin_intro', ['default' => Display::number((string) $default)]) }}</p>

    <form method="GET" action="{{ route('admin.ai_usage.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <div>
            <label for="month" class="label">{{ __('ai_usage.month') }}</label>
            <select id="month" name="month" class="input w-auto">
                @foreach ($months as $value => $label)<option value="{{ $value }}" @selected($month === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="group_by" class="label">{{ __('ai_usage.group_by') }}</label>
            <select id="group_by" name="group_by" class="input w-auto">
                @foreach (['business', 'day', 'feature'] as $g)<option value="{{ $g }}" @selected($group === $g)>{{ __('ai_usage.groups.'.$g) }}</option>@endforeach
            </select>
        </div>
        <button type="submit" class="btn-primary">{{ __('ai_usage.show') }}</button>
    </form>

    <section class="card mb-4">
        <dl class="grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('ai_usage.businesses') }}</dt><dd class="text-lg font-bold text-gray-900">{{ Display::number((string) $totals['businesses']) }}</dd></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('ai_usage.drafts') }}</dt><dd class="text-lg font-bold text-gray-900">{{ Display::number((string) $totals['drafts']) }}</dd></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('ai_usage.failed') }}</dt><dd class="text-lg font-bold text-gray-900">{{ Display::number((string) $totals['failed']) }}</dd></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('ai_usage.blocked') }}</dt><dd class="text-lg font-bold text-gray-900">{{ Display::number((string) $totals['blocked']) }}</dd></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('ai_usage.tokens') }}</dt><dd class="font-bold text-gray-900">{{ __('ai_calls.tokens_split', ['in' => Display::number((string) $totals['input_tokens']), 'out' => Display::number((string) $totals['output_tokens'])]) }}</dd></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('ai_usage.cost') }}</dt><dd class="text-lg font-bold text-gray-900">{{ $usd($totals['cost_usd'], 2) }}</dd>@if ($bdt($totals['cost_usd']))<dd class="text-xs text-gray-500">{{ $bdt($totals['cost_usd']) }}</dd>@endif</div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('ai_usage.avg_per_draft') }}</dt><dd class="text-lg font-bold text-gray-900">{{ $usd($totals['avg_usd'], 6) }}</dd></div>
        </dl>
        @if ($rate === null)
            <p class="mt-3 text-xs text-gray-500">{{ __('ai_usage.rate_missing') }}</p>
        @endif
    </section>

    <section class="card mb-4">
        <h2 class="font-semibold text-gray-900">{{ __('ai_usage.budget_title') }}</h2>
        @if ($budget === null)
            <p class="mt-1 text-sm text-amber-800">{{ __('ai_usage.budget_unset') }}</p>
        @else
            <p class="mt-1 text-sm text-gray-700">{{ __('ai_usage.budget_line', ['spent' => $usd($spent, 2), 'budget' => $usd($budget, 2), 'percent' => Display::number((string) $pct)]) }}</p>
            <div class="mt-2 h-3 w-full overflow-hidden rounded-full bg-gray-100" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
                <div @class(['h-3 rounded-full', 'bg-indigo-600' => $budgetState === 'ok', 'bg-amber-500' => $budgetState === 'warned', 'bg-red-600' => $budgetState === 'reached']) style="width: {{ $pct }}%"></div>
            </div>
            @if ($budgetState === 'reached')
                <p class="mt-2 text-sm text-red-800">{{ __('ai_usage.budget_reached_note') }}</p>
            @endif
        @endif
    </section>

    @if ($rows === [])
        <p class="card text-gray-600">{{ __('ai_usage.empty') }}</p>
    @else
        <div class="space-y-2 sm:hidden">
            @foreach ($rows as $row)
                <div class="card !p-4">
                    <p class="font-medium text-gray-900">{{ $group === 'day' ? Display::number($row['label']) : $row['label'] }}</p>
                    <p class="text-xs text-gray-600">
                        {{ __('ai_usage.drafts') }} {{ Display::number((string) $row['drafts']) }}@if ($row['limit'] !== null) / {{ Display::number((string) $row['limit']) }}@endif
                        · {{ __('ai_usage.failed') }} {{ Display::number((string) $row['failed']) }}
                        · {{ __('ai_usage.blocked') }} {{ Display::number((string) $row['blocked']) }}
                    </p>
                    <p class="text-xs text-gray-500">{{ __('ai_calls.tokens_n', ['n' => Display::number((string) $row['tokens'])]) }} · {{ $usd($row['cost_usd']) }}</p>
                    @if ($row['business_id'])
                        <a href="{{ route('admin.ai_limits.create', ['business_id' => $row['business_id']]) }}" class="mt-1 inline-block text-xs text-indigo-700 hover:underline">{{ __('ai_usage.set_limit') }}</a>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="card overflow-x-auto p-0 hidden sm:block">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('ai_usage.groups.'.$group) }}</th>
                        <th class="text-right">{{ __('ai_usage.drafts') }}</th>
                        @if ($group === 'business')<th class="text-right">{{ __('ai_usage.limit') }}</th>@endif
                        <th class="text-right">{{ __('ai_usage.failed') }}</th>
                        <th class="text-right">{{ __('ai_usage.blocked') }}</th>
                        <th class="text-right">{{ __('ai_usage.tokens') }}</th>
                        <th class="text-right">{{ __('ai_usage.cost') }}</th>
                        @if ($group === 'business')<th class="text-right">{{ __('ui.actions') }}</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $group === 'day' ? Display::number($row['label']) : $row['label'] }}</td>
                            <td class="text-right">{{ Display::number((string) $row['drafts']) }}</td>
                            @if ($group === 'business')<td class="text-right">{{ $row['limit'] === null ? '—' : Display::number((string) $row['limit']) }}</td>@endif
                            <td class="text-right">{{ Display::number((string) $row['failed']) }}</td>
                            <td class="text-right">{{ Display::number((string) $row['blocked']) }}</td>
                            <td class="text-right">{{ Display::number((string) $row['tokens']) }}</td>
                            <td class="text-right whitespace-nowrap">{{ $usd($row['cost_usd']) }}</td>
                            @if ($group === 'business')
                                <td class="text-right whitespace-nowrap">
                                    @if ($row['business_id'])
                                    <a href="{{ route('admin.ai_calls.index', ['q' => $row['label']]) }}" class="btn-link">{{ __('ai_usage.calls') }}</a>
                                    <a href="{{ route('admin.ai_limits.create', ['business_id' => $row['business_id']]) }}" class="btn-link">{{ __('ai_usage.set_limit') }}</a>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.admin>
