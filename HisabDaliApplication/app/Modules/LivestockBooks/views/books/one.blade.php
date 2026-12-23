{{--
    M30.02 Money of one animal, batch, group or pond. Needs $key, $unit, $batch,
    $label, $heads, $still, $sum, $parts, $period, $query, $lines, $worked,
    $trades, $open, $formats, $mayTrade, $mayFinish. Added by hand (batch 25).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $url = route('panel.livestock_books.one', $key); $pond = $unit->isPond();
    $expense = Access::allows('core.ledger.expense.create') && ($open || ($batch === null && ! $unit->isAnimal())) ? route('panel.expenses.create', $batch ? ['operation' => $batch->operation_id] : ['asset' => $unit->asset_id]) : null;
@endphp
<x-layouts.panel :title="$label">
    <a href="{{ route('panel.livestock_books.index', $query) }}" class="btn-link !px-0">← {{ __('livestock_books.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $label }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ implode(' · ', array_filter([$unit->kindName(), $batch?->operation->code, $heads ? __($heads->estimated ? 'livestock_books.about' : 'livestock_books.alive', ['n' => Display::number($heads->alive)]) : null, $batch && ! $open && $batch->operation->ends_on ? __('livestock_books.finish.ended', ['day' => Display::date($batch->operation->ends_on)]) : null])) }}</p>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    <div class="mb-4 flex flex-wrap gap-2 print:hidden">
        @if ($mayTrade && $open)<a href="{{ route('panel.livestock_books.trades.create', ['kind' => 'sale', 'of' => $key]) }}" class="btn-primary">{{ __('livestock_books.new.sale') }}</a><a href="{{ route('panel.livestock_books.trades.create', ['kind' => 'buy', 'of' => $key]) }}" class="btn-secondary">{{ __('livestock_books.new.buy') }}</a>@endif
        @if ($expense)<a href="{{ $expense }}" class="btn-secondary">{{ __('livestock_books.add_cost') }}</a>@endif
        @if ($mayFinish && $open && $batch)<a href="{{ route('panel.livestock_books.finish', $batch) }}" class="btn-secondary">{{ __($pond ? 'livestock_books.finish.title_pond' : 'livestock_books.finish.title') }}</a>@endif
        @if (Access::allows('agri.livestock.unit.view') && Route::has('panel.livestock.show'))<a href="{{ $batch ? route('panel.livestock.batches.show', $batch) : route('panel.livestock.show', $unit) }}" class="btn-link">{{ __('livestock_books.to_units') }}</a>@endif
    </div>
    @include('livestock_books::partials.period', ['url' => $url, 'keep' => []])
    @include('livestock_books::partials.money')

    @if ($heads && $batch)
        <p class="card mb-3 !p-3 text-sm text-gray-700">@foreach (array_filter(['in' => $heads->in, 'dead' => $heads->dead, 'sold' => $heads->sold, 'home' => $heads->home, 'given' => $heads->given, 'other' => $heads->other]) + ($heads->counted !== 0 ? ['counted' => $heads->counted] : []) + ['alive' => $heads->alive] as $what => $n){{ __('livestock_books.summary.'.$what) }} {{ Display::number($n) }}@if (! $loop->last) · @endif @endforeach</p>
    @endif

    @if ($worked['facts'] !== [] || $worked['needs'] !== [])
        <section class="card mb-4" aria-labelledby="facts"><h2 id="facts" class="font-semibold">{{ __('livestock_books.facts_title') }}</h2>
            @if ($worked['facts'] !== [])<ul class="divide-y divide-gray-100 text-sm">@foreach ($worked['facts'] as $f)<li class="py-2"><span class="flex justify-between gap-3"><span>{{ __('livestock_books.facts.'.$f['key']) }}</span><strong class="shrink-0">{{ $f['value'] }}</strong></span><span class="block text-xs text-gray-600">{{ implode(' ', $f['from']) }}</span></li>@endforeach</ul>@endif
            @foreach ($worked['needs'] as $need)<p class="mt-1 text-xs text-gray-600">{{ $need }}</p>@endforeach
        </section>
    @endif

    @if ($parts->isNotEmpty())
        <section class="card mb-4" aria-labelledby="batches"><h2 id="batches" class="font-semibold">{{ __('livestock_books.batches_title') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($parts as $r)<li class="flex justify-between gap-3 py-2"><span class="min-w-0">@if ($r->batch)<a href="{{ route('panel.livestock_books.one', ['key' => $r->key] + $query) }}" class="hover:underline">{{ $r->batch->operation->title }}</a>@else{{ __('livestock_books.unit_level') }}@endif<span class="block text-xs text-gray-600">{{ __('livestock_books.columns.cost') }} {{ Money::signed($r->money['cost']) }} · {{ __('livestock_books.columns.income') }} {{ Money::signed($r->money['income']) }}</span></span><span class="shrink-0 font-medium">{{ Money::signed($r->money['left']) }}</span></li>@endforeach</ul>
        </section>
    @endif

    @if ($trades->isNotEmpty())
        <section class="card mb-4" aria-labelledby="trades"><div class="flex justify-between gap-3"><h2 id="trades" class="font-semibold">{{ __('livestock_books.last_trades') }}</h2><a href="{{ route('panel.livestock_books.trades.index', ['of' => $key]) }}" class="btn-link !px-0 text-sm">{{ __('livestock_books.see_all') }}</a></div>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($trades as $trade)@include('livestock_books::partials.trade_row', ['who' => null])@endforeach</ul></section>
    @endif

    <section class="card mb-3" aria-labelledby="lines"><h2 id="lines" class="font-semibold">{{ __('livestock_books.lines_title') }}</h2>
        @if ($lines->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('livestock_books.no_lines') }}</p>
        @else<ul class="divide-y divide-gray-100 text-sm">@foreach ($lines as $l)<li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0">{{ $l->heading }}<span class="block break-words text-xs text-gray-600">{{ Display::date(Carbon::parse($l->day)) }}@if ($l->number) · @if (VoucherAccess::canView((string) $l->voucher_type))<a href="{{ route('panel.vouchers.show', $l->voucher_id) }}" class="underline">{{ $l->number }}</a>@else{{ $l->number }}@endif @endif @if ($l->said) · {{ $l->said }}@endif</span></span><span @class(['shrink-0 font-medium', 'text-emerald-700' => $l->income])>{{ $l->income ? '+' : '' }}{{ Money::signed($l->paisa) }}</span></li>@endforeach</ul>@endif
    </section>
    <div class="my-3 space-y-1 text-xs text-gray-500"><p>{{ __('livestock_books.income_note') }}</p><p>{{ __('livestock_books.own_work') }}</p></div>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.livestock_books.one', ['key' => $key] + $query + ['export' => $f])])
</x-layouts.panel>
