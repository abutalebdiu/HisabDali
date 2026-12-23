{{-- M33.05 One asset: its value in the books, its rule, year by year, and what can be done. Needs $book, $term, $there, $plan, $waiting, $mayDrop, $mayCancel, $formats. Added by hand (batch 25). --}}
@php
    use App\Modules\Depreciation\Support\Books; use App\Modules\Depreciation\Support\Runs; use App\Modules\Ledger\Support\Money; use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Access\Access; use App\Support\Display;
    $manage = Access::allows('core.asset.depreciation.manage'); $post = Access::allows('core.asset.depreciation.post'); $asset = $book->asset;
    $columns = array_values(array_filter(['open', array_filter(array_column($plan['rows'], 'moved')) === [] ? null : 'moved', 'written', $book->isActive() ? 'planned' : null, 'close']));
@endphp
<x-layouts.panel :title="$asset->name">
    <a href="{{ route('panel.depreciation.index') }}" class="btn-link !px-0">← {{ __('depreciation.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $asset->label() }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $asset->typeLabel() }} · {{ __('depreciation.register.since', ['date' => Display::date($book->used_from)]) }}</p>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @if ($book->state === 'cancelled')<p class="card mb-3 text-sm text-red-700" role="status">{{ __('depreciation.show.cancelled') }}</p>@endif
    @if ($book->disposal)<p class="card mb-3 text-sm" role="status">{{ __('depreciation.kinds.'.$book->disposal->kind) }}, {{ Display::date($book->disposal->gone_on) }}. <a href="{{ route('panel.depreciation.disposals.show', $book->disposal) }}" class="btn-link !px-0">{{ __('depreciation.show.see_gone') }}</a></p>@endif
    @if ($waiting && ($waiting['changed'] !== [] || $waiting['closed'] !== []))<p class="card mb-3 border-amber-200 bg-amber-50 text-sm" role="status">{{ __('depreciation.stuck.'.($waiting['changed'] !== [] ? 'changed' : 'closed')) }}</p>@endif

    @if ($book->isActive())
        <dl class="mb-3 grid grid-cols-3 gap-2 text-sm">
            @foreach (['cost' => $there['cost'], 'lost' => $there['lost'], 'value' => $there['cost'] - $there['lost']] as $key => $paisa)<div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('depreciation.register.columns.'.$key) }}</dt><dd class="font-semibold sm:text-xl">{{ Money::signed($paisa) }}</dd></div>@endforeach
        </dl>
    @endif
    <section class="card mb-3 text-sm" aria-labelledby="rule-title">
        <h2 id="rule-title" class="font-semibold">{{ __('depreciation.fields.rule') }}</h2>
        <p class="mt-1">{{ Books::rule($term) }}</p>
        <p class="mt-1 text-xs text-gray-600">{{ __('depreciation.show.confirmed', ['name' => $term->confirmer?->name ?? '', 'date' => Display::date($term->confirmed_at->setTimezone('Asia/Dhaka'))]) }}@if ($term->wears()) {{ __('depreciation.show.from', ['date' => Display::date($term->effective_on)]) }}@endif @if ($term->note) {{ $term->note }}@endif</p>
        @if ($book->terms->whereNull('dropped_at')->count() > 1)
            <details class="mt-2 text-xs"><summary class="cursor-pointer">{{ __('depreciation.show.older_rules') }}</summary><ul class="mt-1 space-y-1">@foreach ($book->terms->whereNull('dropped_at')->skip(1) as $old)<li>{{ Display::date($old->effective_on) }}: {{ Books::rule($old) }}</li>@endforeach</ul></details>
        @endif
        <p class="mt-2 flex flex-wrap gap-x-4">
            @if ($book->voucher && VoucherAccess::canView('asset_cost'))<a href="{{ route('panel.vouchers.show', $book->voucher) }}" class="btn-link !px-0">{{ __('depreciation.show.voucher', ['number' => $book->voucher->number]) }}</a>@endif
            @if ($asset->asset_type === 'land')@allowed('agri.farm.plot.view')<a href="{{ route('panel.plots.show', $asset) }}" class="btn-link !px-0">{{ __('depreciation.show.asset_page') }}</a>@endallowed
            @else @allowed('core.asset.asset.view')<a href="{{ route('panel.assets.show', $asset) }}" class="btn-link !px-0">{{ __('depreciation.show.asset_page') }}</a>@endallowed @endif
        </p>
    </section>

    @if ($plan['rows'] !== [])
        <section class="card mb-3 overflow-x-auto" aria-labelledby="plan-title">
            <h2 id="plan-title" class="mb-2 font-semibold">{{ __('depreciation.plan.title') }}</h2>
            <table class="w-full text-sm">
                <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500"><th class="px-2 py-1.5 font-medium">{{ __('depreciation.plan.columns.year') }}</th>@foreach ($columns as $c)<th class="px-2 py-1.5 text-right font-medium">{{ __('depreciation.plan.columns.'.$c) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-100">@foreach ($plan['rows'] as $r)<tr @class(['text-gray-500' => $r['written'] === 0 && $r['moved'] === 0])><td class="whitespace-nowrap px-2 py-1.5">{{ Display::digits($r['year']) }}</td>@foreach ($columns as $c)<td class="whitespace-nowrap px-2 py-1.5 text-right">{{ $r[$c] === 0 && in_array($c, ['moved', 'written', 'planned'], true) ? '' : Money::signed($r[$c]) }}</td>@endforeach</tr>@endforeach</tbody>
            </table>
            <p class="mt-2 text-xs text-gray-500">@if ($plan['more']){{ __('depreciation.plan.more') }} @endif{{ $term->wears() ? __('depreciation.days_rule') : '' }}</p>
            @include('depreciation::partials.formats')
        </section>
    @endif

    @if ($book->lines->isNotEmpty())
        <details class="card mb-3 text-sm"><summary class="cursor-pointer font-medium">{{ __('depreciation.show.lines') }}</summary>
            <ul class="mt-2 divide-y divide-gray-100">@foreach ($book->lines->sortByDesc('to_on') as $line)<li class="flex justify-between gap-3 py-1.5"><span>@if ($line->run)<a href="{{ route('panel.depreciation.runs.show', $line->run) }}" class="hover:underline">{{ Runs::label($line->run->period_kind, $line->run->starts_on->toDateString(), $line->run->ends_on->toDateString()) }}</a>@else{{ __('depreciation.show.last_days') }}@endif <span class="text-xs text-gray-500">{{ Display::date($line->from_on) }} - {{ Display::date($line->to_on) }}</span></span><span>{{ Money::show($line->amount_paisa) }}</span></li>@endforeach</ul>
        </details>
    @endif

    @if ($book->isActive())
        <div class="flex flex-wrap gap-2 print:hidden">
            @if ($post)<a href="{{ route('panel.depreciation.disposals.create', $book) }}" class="btn-primary">{{ __('depreciation.show.sell') }}</a>@endif
            @if ($manage)<a href="{{ route('panel.depreciation.books.terms', $book) }}" class="btn-secondary">{{ __('depreciation.show.change') }}</a>@endif
        </div>
        @if ($manage && $mayDrop)@include('depreciation::partials.undo', ['url' => route('panel.depreciation.books.drop', $book), 'label' => __('depreciation.show.drop'), 'help' => __('depreciation.show.drop_help')])@endif
        @if ($manage && $mayCancel)@include('depreciation::partials.undo', ['url' => route('panel.depreciation.books.cancel', $book), 'label' => __('depreciation.show.cancel'), 'help' => __('depreciation.show.cancel_help')])@endif
    @endif
</x-layouts.panel>
