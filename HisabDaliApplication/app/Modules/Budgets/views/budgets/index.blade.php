{{--
    M23.07 The budget of a month next to what was spent (/panel/budgets). Added by hand (batch 23).
    Needs $sheet (Budgets\Support\Sheet), $month, $asset, $assets, $home, $query, $copy, $formats.
--}}
@php
    use App\Modules\Budgets\Support\Months;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Access\Access;
    use App\Support\Display;

    $manage = Access::allows('core.report.budget.manage');
    // Batch 32: a person's or a family's own book has its own list of expenses, and a first budget in two minutes.
    $own = $asset === null && \App\Modules\Home\Support\Home::is(\App\Support\Access\CurrentBusiness::get()) && Access::allows('home.personal.money.view');
    $now = Months::now();
    $to = $month === $now ? Months::today()->toDateString() : Months::last($month);
    $entries = $own && $month <= $now ? fn (?string $id) => route('panel.home_money.expenses', array_filter(['month' => $month, 'heading' => $id])) : ($month <= $now && Access::allows('core.report.expense.view')
        ? fn (?string $id) => route('panel.reports.expense', ['period' => 'custom', 'from' => Months::first($month), 'to' => $to, 'group_by' => 'voucher', 'filter' => array_filter(['account_ids' => $id === null ? null : [$id], 'asset_id' => $asset?->getKey()])])
        : fn (?string $id) => null);
    $go = fn (string $m) => route('panel.budgets.index', array_filter(['month' => $m, 'asset' => $asset?->getKey()]));
    $top = $sheet->top();
@endphp
<x-layouts.panel :title="__('budgets.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold sm:text-2xl">{{ __('budgets.title') }}</h1>
            <p class="max-w-2xl text-sm text-gray-600">{{ __($home ? 'budgets.intro_home' : 'budgets.intro') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($manage && ! $sheet->isEmpty())<a href="{{ route('panel.budgets.edit', $query) }}" class="btn-primary">{{ __('budgets.change') }}</a>@endif
            <a href="{{ route('panel.budgets.months') }}" class="btn-secondary">{{ __('budgets.months') }}</a>
            @if ($manage)<a href="{{ route('panel.budgets.settings') }}" class="btn-secondary">{{ __('budgets.settings.short') }}</a>@endif
        </div>
    </div>

    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif

    <nav class="mb-3 flex items-center justify-between gap-2 rounded-xl border border-gray-200 bg-white px-2 py-1.5" aria-label="{{ __('budgets.month') }}">
        @if (Months::inReach(Months::add($month, -1)))<a href="{{ $go(Months::add($month, -1)) }}" class="btn-link" rel="prev">← {{ Months::label(Months::add($month, -1)) }}</a>@else<span></span>@endif
        <strong class="text-center">{{ Months::label($month) }}</strong>
        @if (Months::inReach(Months::add($month, 1)))<a href="{{ $go(Months::add($month, 1)) }}" class="btn-link" rel="next">{{ Months::label(Months::add($month, 1)) }} →</a>@else<span></span>@endif
    </nav>

    @if ($asset || $assets->isNotEmpty())
        <div class="mb-3 flex gap-2 overflow-x-auto pb-1" role="group" aria-label="{{ __('budgets.asset') }}">
            @foreach ([['', __('budgets.whole_business.'.($home ? 'home' : 'business'))], ...$assets->map(fn ($a) => [(string) $a->getKey(), $a->label()])->all()] as [$key, $label])
                <a href="{{ route('panel.budgets.index', array_filter(['month' => $month, 'asset' => $key])) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => (string) $asset?->getKey() === $key, 'border-gray-200 text-gray-700' => (string) $asset?->getKey() !== $key])>{{ $label }}</a>
            @endforeach
        </div>
        @if ($asset)<p class="mb-3 text-sm text-gray-600">{{ __('budgets.only_asset', ['asset' => $asset->label()]) }}</p>@endif
    @endif

    @if ($sheet->isEmpty())
        <section class="card mb-4">
            <h2 class="font-semibold">{{ __('budgets.empty_title', ['month' => Months::label($month)]) }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __($manage ? 'budgets.empty' : 'budgets.empty_viewer') }}</p>
            @if ($manage)
                <div class="mt-3 flex flex-wrap gap-2">
                    @if ($own && $month === $now)<a href="{{ route('panel.home_money.first_budget') }}" class="btn-primary">{{ __('budgets.quick') }}</a>@endif
                    <a href="{{ route('panel.budgets.edit', $query) }}" class="{{ $own && $month === $now ? 'btn-secondary' : 'btn-primary' }}">{{ __('budgets.make') }}</a>
                    @if ($copy)
                        <form method="POST" action="{{ route('panel.budgets.save') }}">
                            @csrf @method('PUT')
                            @foreach ($query as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                            <button type="submit" name="fill" value="copy" class="btn-secondary">{{ __('budgets.copy', ['month' => Months::label(Months::add($month, -1))]) }}</button>
                        </form>
                    @endif
                </div>
            @endif
        </section>
    @else
        <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="card !p-4"><p class="text-xs text-gray-500">{{ __($sheet->whole ? 'budgets.all' : 'budgets.headings_together') }}: {{ __('budgets.cols.limit') }}</p><p class="mt-0.5 text-lg font-semibold">{{ Money::show($top['limit']) }}</p></div>
            <div class="card !p-4"><p class="text-xs text-gray-500">{{ __('budgets.cols.used') }}</p><p class="mt-0.5 text-lg font-semibold">{{ Money::signed($top['used']) }}</p></div>
            <div class="card !p-4"><p class="text-xs text-gray-500">{{ __($top['left'] < 0 ? 'budgets.over_card' : 'budgets.cols.left') }}</p><p @class(['mt-0.5 text-lg font-semibold', 'text-red-700' => $top['left'] < 0, 'text-emerald-700' => $top['left'] >= 0])>{{ Money::show(abs($top['left'])) }}</p></div>
        </div>

        @if ($sheet->whole)
            <section class="card mb-3">@include('budgets::partials.line', ['l' => $sheet->whole, 'url' => $entries(null), 'strong' => true])</section>
            @if ($sheet->limits > $sheet->whole['limit'])
                <p class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('budgets.more_than_whole', ['headings' => Money::show($sheet->limits), 'whole' => Money::show($sheet->whole['limit'])]) }}</p>
            @endif
        @endif

        @if ($sheet->lines !== [])
            <section class="card mb-4" aria-labelledby="lines-title">
                <h2 id="lines-title" class="font-semibold">{{ __('budgets.lines_title') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($sheet->lines as $l)<li class="py-3">@include('budgets::partials.line', ['l' => $l, 'url' => $entries($l['id']), 'strong' => false])</li>@endforeach
                </ul>
            </section>
        @endif
    @endif

    @if ($sheet->others !== [])
        <section class="card mb-4" aria-labelledby="others-title">
            <h2 id="others-title" class="font-semibold">{{ __($sheet->isEmpty() ? 'budgets.spent_title' : 'budgets.others_title') }}</h2>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach ($sheet->others as $o)
                    <li class="flex items-baseline justify-between gap-3 py-2">
                        <span class="min-w-0 break-words">@if ($entries($o['id']))<a href="{{ $entries($o['id']) }}" class="hover:underline">{{ $o['label'] }}</a>@else{{ $o['label'] }}@endif</span>
                        <span class="shrink-0 font-medium">{{ Money::signed($o['used']) }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($manage && ! $sheet->isEmpty())<a href="{{ route('panel.budgets.edit', $query) }}" class="btn-link mt-1 inline-block !px-0">{{ __('budgets.give_budget') }}</a>@endif
        </section>
    @endif

    <div class="mb-4 space-y-1 text-xs text-gray-500">
        @if ($sheet->likely !== null && ! $sheet->isEmpty())<p>{{ __('budgets.guess_help') }}</p>@endif
        <p>{{ __($home ? 'budgets.source_home' : 'budgets.source') }}@if (! $home) {{ __('budgets.source_goods') }}@endif</p>
    </div>

    @if ($formats !== [])
        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('reports.export.title') }}">
            @foreach ($formats as $f)
                <a href="{{ route('panel.budgets.index', $query + ['export' => $f]) }}" class="btn-secondary !px-3 !py-1.5" @if ($f === 'pdf') target="_blank" rel="noopener" @endif>@include('site.partials.icon', ['name' => $f === 'pdf' ? 'doc' : 'download', 'class' => 'h-4 w-4']) {{ __('reports.export.formats.'.$f) }}</a>
            @endforeach
        </div>
    @endif
    {{-- Batch 33 (M53.03): a family has a budget of the year beside it. --}}
    @includeIf('family_year::partials.from_budget')
</x-layouts.panel>
