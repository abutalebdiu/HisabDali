{{--
    M13.10 All instalments (/panel/instalments): late ones first, then the next
    days; what is bought, loans taken and given, and what is finished on tabs;
    sums by month. Added by hand (batch 21).
--}}
@php
    use App\Modules\Instalments\Support\InstalmentSettings;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $days = Display::number(InstalmentSettings::get('days_ahead'));
@endphp
<x-layouts.panel :title="__('instalments.title')">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('instalments.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('instalments.intro') }}</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.instalments.print', array_filter(['q' => $search, 'kind' => $kind])) }}" class="btn-secondary">{{ __('instalments.print') }}</a>
            @allowed('core.ledger.instalment.create')<a href="{{ route('panel.instalments.create') }}" class="btn-primary">+ {{ __('instalments.new') }}</a>@endallowed
        </div>
    </div>

    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
        <div class="card !p-4"><p class="text-xs text-gray-500">{{ __('instalments.sums.late_pay') }}</p><p @class(['mt-0.5 text-lg font-semibold', 'text-red-700' => $sums['late']['pay'] > 0])>{{ Money::show($sums['late']['pay']) }}</p></div>
        <div class="card !p-4"><p class="text-xs text-gray-500">{{ __('instalments.sums.this_month') }}</p><p class="mt-0.5 text-lg font-semibold">{{ Money::show(reset($sums['months'])['pay'] ?? 0) }}</p></div>
        @if ($seesLoans)<div class="card col-span-2 !p-4 sm:col-span-1"><p class="text-xs text-gray-500">{{ __('instalments.sums.late_get') }}</p><p @class(['mt-0.5 text-lg font-semibold', 'text-emerald-700' => $sums['late']['get'] > 0])>{{ Money::show($sums['late']['get']) }}</p></div>@endif
    </div>

    <nav class="mb-4 flex gap-1 overflow-x-auto border-b border-gray-200" aria-label="{{ __('instalments.title') }}">
        @foreach ($tabs as $key)
            <a href="{{ route('panel.instalments.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif @class(['-mb-px whitespace-nowrap border-b-2 px-3 py-2 text-sm', 'border-emerald-600 font-medium text-emerald-700' => $tab === $key, 'border-transparent text-gray-600 hover:text-gray-900' => $tab !== $key])>{{ __('instalments.tabs.'.$key) }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('panel.instalments.index') }}" class="mb-4 flex flex-wrap gap-2 sm:flex-nowrap" role="search">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('instalments.search') }}" aria-label="{{ __('instalments.search') }}" class="input w-full sm:flex-1">
        @if ($tab === 'due' && $seesLoans)
            <select name="kind" class="input w-full sm:w-48" aria-label="{{ __('instalments.all_kinds') }}" onchange="this.form.submit()">
                <option value="">{{ __('instalments.all_kinds') }}</option>
                @foreach (['bought', 'taken', 'given'] as $k)<option value="{{ $k }}" @selected($kind === $k)>{{ __('instalments.kinds.'.$k) }}</option>@endforeach
            </select>
        @endif
        <button type="submit" class="btn-secondary shrink-0">{{ __('ui.search') }}</button>
    </form>

    @if ($tab === 'due')
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-5 lg:col-span-2">
                @if ($late === [] && $soon === [])
                    <p class="card text-gray-600">{{ $search === '' ? __('instalments.none_due', ['days' => $days]) : __('instalments.no_match') }}</p>
                @endif
                @foreach (['late' => [__('instalments.late_title'), $late], 'soon' => [__('instalments.soon_title', ['days' => $days]), $soon]] as $key => [$heading, $items])
                    @if ($items !== [])
                        <section aria-labelledby="{{ $key }}-title"><h2 id="{{ $key }}-title" class="mb-2 font-semibold">{{ $heading }} <span class="text-sm font-normal text-gray-500">({{ Display::number(count($items)) }})</span></h2>
                            <ul class="space-y-3">@foreach ($items as $item)@include('instalments::partials.item', ['item' => $item])@endforeach</ul></section>
                    @endif
                @endforeach
            </div>
            <aside>@include('instalments::partials.months')</aside>
        </div>
    @elseif (in_array($tab, ['bought', 'done'], true))
        @if ($plans === [])<p class="card text-gray-600">{{ $search === '' ? __('instalments.none.'.$tab) : __('instalments.no_match') }}</p>@endif
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ($plans as $row)
                <li class="min-w-0"><a href="{{ route('panel.instalments.show', $row['plan']) }}" class="card block !p-4 transition hover:border-emerald-300">
                    <span class="flex items-start justify-between gap-2"><span class="font-medium">{{ $row['plan']->asset->name }}</span><span class="shrink-0 text-sm font-semibold">{{ Money::show($row['money']['left']) }}</span></span>
                    <span class="block truncate text-sm text-gray-600">{{ $row['plan']->party->name }} · {{ $row['plan']->code }}</span>
                    <span class="mt-1 flex flex-wrap gap-2 text-xs">
                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ __('instalments.plan_states.'.$row['plan']->state) }}</span>
                        @unless ($row['plan']->isCancelled())<span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ __('instalments.show.progress', ['count' => Display::number($row['plan']->count), 'paid' => Display::number($row['paid'])]) }}</span>@endunless
                        @if ($row['plan']->isActive() && $row['next'])<span @class(['rounded-full px-2 py-0.5', 'bg-amber-100 text-amber-800' => $row['next']['state'] === 'late', 'bg-sky-50 text-sky-700' => $row['next']['state'] !== 'late'])>{{ Display::date(\Carbon\CarbonImmutable::parse($row['next']['due_on'])) }} · {{ Money::show($row['next']['left']) }}</span>@endif
                    </span>
                </a></li>
            @endforeach
        </ul>
    @else
        <p class="mb-3 text-sm text-gray-600">{{ __('instalments.loans_note') }}</p>
        @if ($loans === [])<p class="card text-gray-600">{{ $search === '' ? __('instalments.none.'.$tab) : __('instalments.no_match') }}</p>@endif
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ($loans as $row)
                <li class="min-w-0"><a href="{{ route('panel.loans.show', $row['loan']) }}" class="card block !p-4 transition hover:border-emerald-300">
                    <span class="flex items-start justify-between gap-2"><span class="font-medium">{{ $row['loan']->party?->name }}</span><span class="shrink-0 text-sm font-semibold">{{ Money::show($row['left']) }}</span></span>
                    <span class="block truncate text-sm text-gray-600">{{ $row['loan']->name }} · {{ $row['loan']->code }}</span>
                    <span class="mt-1 block text-xs text-gray-700">{{ $row['next'] ? __('instalments.show.next').': '.Display::date(\Carbon\CarbonImmutable::parse($row['next']['due_on'])).' · '.Money::show($row['next']['amount'] - $row['next']['paid']) : ($row['loan']->due_on ? __('instalments.last_day').': '.Display::date($row['loan']->due_on) : __('instalments.no_plan_days')) }}</span>
                </a></li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
