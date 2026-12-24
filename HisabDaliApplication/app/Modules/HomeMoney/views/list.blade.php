{{-- M52.01 The expenses or the income of a month. Needs $kind, $month, $title, $filters, $totals, $page, $days, $besides, $headings, $places, $query. Added by hand (batch 32). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Access\Access;
    use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('home_money.'.$k, $v);
    $here = 'panel.home_money.'.$kind.'s';
    $max = max(1, ...array_map(fn ($r) => $r['amount'], $totals['by_account'] ?: [['amount' => 1]]));
@endphp
<x-layouts.panel :title="$title">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('titles.'.$kind) }}</h1>
        @if (Access::allows('home.personal.money.record'))<a href="{{ route('panel.home_money.create', ['kind' => $kind]) }}" class="btn-primary">+ {{ $w('write.'.$kind) }}</a>@endif
    </div>
    @include('home_money::partials.month_nav', ['month' => $month, 'to' => fn (string $m) => route($here, ['month' => $m] + $query)])

    <section class="card mb-4">
        <p class="text-sm text-gray-500">{{ $w($filters === [] ? 'list.sum.'.$kind : 'list.found') }}</p>
        <p class="text-2xl font-semibold">{{ Money::show($totals['total']) }}</p>
        @if ($besides !== 0)<p class="help">{{ $w('list.besides', ['amount' => Money::signed($besides)]) }}</p>@endif
        @if ($totals['by_account'] !== [] && ! isset($filters['account_id']))
            <ul class="mt-3 space-y-2 text-sm">
                @foreach ($totals['by_account'] as $r)
                    <li><a href="{{ route($here, ['heading' => $r['account']->getKey()] + $query) }}" class="block hover:underline">
                        <span class="flex justify-between gap-3"><span class="min-w-0 break-words">{{ $r['account']->label() }}</span><span class="shrink-0 font-medium">{{ Money::show($r['amount']) }}</span></span>
                        <span class="mt-1 block h-2 overflow-hidden rounded-full bg-gray-100"><span class="block h-full {{ $kind === 'income' ? 'bg-emerald-600' : 'bg-sky-600' }}" style="width: {{ max(1, intdiv($r['amount'] * 100, $max)) }}%"></span></span>
                    </a></li>
                @endforeach
            </ul>
        @endif
    </section>

    <form method="GET" action="{{ route($here) }}" class="mb-4 grid gap-2 sm:grid-cols-4" role="search">
        <input type="hidden" name="month" value="{{ $month }}">
        <select name="heading" class="input" aria-label="{{ $w('fields.heading') }}"><option value="">{{ $w('list.all_headings') }}</option>@foreach ($headings as $id => $label)<option value="{{ $id }}" @selected(($filters['account_id'] ?? null) === $id)>{{ $label }}</option>@endforeach</select>
        <select name="account" class="input" aria-label="{{ $w('fields.account_id') }}"><option value="">{{ $w('list.all_accounts') }}</option>@foreach ($places as $id => $label)<option value="{{ $id }}" @selected(($filters['payment_account_id'] ?? null) === $id)>{{ $label }}</option>@endforeach</select>
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="input" placeholder="{{ $w('list.search') }}" aria-label="{{ $w('list.search') }}">
        <span class="flex gap-2"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>@if ($filters !== [])<a href="{{ route($here, ['month' => $month]) }}" class="btn-link self-center">{{ __('ui.clear') }}</a>@endif</span>
    </form>

    @if ($days === [])
        <p class="card text-gray-600">{{ $w($filters === [] ? 'list.empty.'.$kind : 'list.nothing') }}</p>
    @else
        @include('home_money::partials.days', ['days' => $days])
        <div class="my-4">{{ $page->links() }}</div>
        <div class="flex flex-wrap gap-2">
            @foreach (['pdf' => 'print', 'xlsx' => 'excel'] as $f => $label)<a href="{{ route($here, $query + ['export' => $f]) }}" class="btn-secondary" @if ($f === 'pdf') target="_blank" rel="noopener" @endif>@include('site.partials.icon', ['name' => $f === 'pdf' ? 'doc' : 'download', 'class' => 'h-4 w-4']) {{ $w($label) }}</a>@endforeach
        </div>
    @endif
</x-layouts.panel>
