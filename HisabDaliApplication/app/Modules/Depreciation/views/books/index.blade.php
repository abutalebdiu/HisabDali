{{--
    M33.05 All assets of the books with cost, depreciation and value
    (/panel/depreciation?year=2026-07-01). Cards on a phone, a table on a wide
    screen; the sums are those of the ledger. Needs $years, $year, $to,
    $types, $type, $register, $waiting, $missing, $missingCount, $formats.
    Added by hand (batch 25).
--}}
@php
    use App\Modules\Depreciation\Support\DepreciationReport; use App\Modules\Depreciation\Support\Runs; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $columns = ['cost', 'before', 'year', 'moved', 'lost', 'value'];
    $first = $waiting['periods'][0] ?? null;
    $empty = $register['rows'] === [] && $register['loose'] === null;
    $may = Access::allows('core.asset.depreciation.manage');
@endphp
<x-layouts.panel :title="__('depreciation.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('depreciation.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('depreciation.intro') }}</p>
    @include('depreciation::partials.nav', ['at' => 'books'])
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif

    @if ($first)
        <div class="card mb-3 border-amber-200 bg-amber-50 text-sm"><p>{{ __('depreciation.waits', ['period' => Runs::label($first['kind'], $first['starts_on'], $first['ends_on']), 'amount' => Money::show($first['total'])]) }}</p>
            @allowed('core.asset.depreciation.post')<a href="{{ route('panel.depreciation.runs.create') }}" class="btn-primary mt-2">{{ __('depreciation.see_and_post') }}</a>@endallowed</div>
    @endif
    @include('depreciation::partials.stuck')

    @if ($empty)
        <div class="card text-sm"><p class="font-medium">{{ __('depreciation.empty') }}</p><p class="mt-1 text-gray-600">{{ __('depreciation.empty_help') }}</p></div>
    @else
        <form method="GET" class="mb-3 flex flex-wrap items-end gap-3 print:hidden">
            <div><label for="year" class="label">{{ __('depreciation.fields.year') }}</label><select id="year" name="year" class="input">@foreach ($years as $value => $text)<option value="{{ $value }}" @selected($value === $year)>{{ $text }}</option>@endforeach</select></div>
            <div><label for="type" class="label">{{ __('depreciation.fields.type') }}</label><select id="type" name="type" class="input"><option value="">{{ __('depreciation.all_types') }}</option>@foreach ($types as $value => $text)<option value="{{ $value }}" @selected($value === $type)>{{ $text }}</option>@endforeach</select></div>
            <button type="submit" class="btn-secondary">{{ __('depreciation.show_list') }}</button>
        </form>
        <p class="mb-2 text-sm text-gray-600">{{ __('depreciation.register.until', ['date' => Display::date(CarbonImmutable::parse($to))]) }}</p>
        <dl class="mb-3 grid grid-cols-3 gap-2 text-sm">
            @foreach (['cost', 'lost', 'value'] as $c)<div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('depreciation.register.columns.'.$c) }}</dt><dd class="font-semibold sm:text-xl">{{ Money::signed($register['totals'][$c]) }}</dd></div>@endforeach
        </dl>
        <ul class="space-y-2 lg:hidden">
            @foreach ($register['rows'] as $r)
                <li class="card !p-3 text-sm">
                    <div class="flex items-start justify-between gap-3"><span class="min-w-0 font-medium">@if ($r['book'])<a href="{{ route('panel.depreciation.books.show', $r['book']) }}" class="hover:underline">{{ $r['asset']->label() }}</a>@else{{ $r['asset']->label() }}@endif</span><span class="shrink-0 text-right"><span class="block text-xs text-gray-500">{{ __('depreciation.register.columns.value') }}</span><span class="font-semibold">{{ Money::signed($r['value']) }}</span></span></div>
                    <p class="mt-1 text-xs text-gray-600">{{ DepreciationReport::state($r['book']) }}</p>
                    <p class="mt-1 text-xs text-gray-600">@foreach (['cost', 'year', 'lost'] as $c){{ __('depreciation.register.columns.'.$c) }} {{ Money::signed($r[$c]) }}@if (! $loop->last) · @endif @endforeach</p>
                    @if ($r['book'] === null && $may && $r['asset']->isActive() && $r['asset']->isOwn())<a href="{{ route('panel.depreciation.books.create', $r['asset']) }}" class="btn-link !px-0 text-sm">{{ __('depreciation.set_rule') }}</a>@endif
                </li>
            @endforeach
            @if ($register['loose'])<li class="card !p-3 text-sm"><p class="font-medium">{{ __('depreciation.register.loose') }}: {{ Money::signed($register['loose']['value']) }}</p><p class="mt-1 text-xs text-gray-600">{{ __('depreciation.register.loose_help') }}</p></li>@endif
        </ul>
        <div class="card hidden overflow-x-auto p-0 text-sm lg:block">
            <table class="w-full">
                <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500"><th class="px-3 py-2 font-medium">{{ __('depreciation.register.columns.asset') }}</th><th class="px-3 py-2 font-medium">{{ __('depreciation.register.columns.rule') }}</th>@foreach ($columns as $c)<th class="px-3 py-2 text-right font-medium">{{ __('depreciation.register.columns.'.$c) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($register['rows'] as $r)
                        <tr><td class="px-3 py-2">@if ($r['book'])<a href="{{ route('panel.depreciation.books.show', $r['book']) }}" class="font-medium hover:underline">{{ $r['asset']->label() }}</a><span class="block text-xs text-gray-500">{{ __('depreciation.register.since', ['date' => Display::date($r['book']->used_from)]) }}</span>@else{{ $r['asset']->label() }}@endif</td>
                            <td class="px-3 py-2 text-xs text-gray-600">{{ DepreciationReport::state($r['book']) }}@if ($r['book'] === null && $may && $r['asset']->isActive() && $r['asset']->isOwn()) <a href="{{ route('panel.depreciation.books.create', $r['asset']) }}" class="btn-link !px-0">{{ __('depreciation.set_rule') }}</a>@endif</td>
                            @foreach ($columns as $c)<td @class(['whitespace-nowrap px-3 py-2 text-right', 'font-semibold' => $c === 'value'])>{{ $r[$c] === 0 && $c !== 'value' ? '' : Money::signed($r[$c]) }}</td>@endforeach</tr>
                    @endforeach
                    @if ($register['loose'])<tr class="text-gray-600"><td class="px-3 py-2" colspan="2">{{ __('depreciation.register.loose') }}<span class="block text-xs">{{ __('depreciation.register.loose_help') }}</span></td>@foreach ($columns as $c)<td class="whitespace-nowrap px-3 py-2 text-right">{{ $register['loose'][$c] === 0 ? '' : Money::signed($register['loose'][$c]) }}</td>@endforeach</tr>@endif
                </tbody>
                <tfoot><tr class="border-t border-gray-300 font-semibold"><td class="px-3 py-2" colspan="2">{{ __('depreciation.register.total') }}</td>@foreach ($columns as $c)<td class="whitespace-nowrap px-3 py-2 text-right">{{ Money::signed($register['totals'][$c]) }}</td>@endforeach</tr></tfoot>
            </table>
        </div>
        <p class="mt-2 text-xs text-gray-500">{{ __('depreciation.register.note') }}</p>
        @include('depreciation::partials.formats')
    @endif

    @if ($may && $missingCount > 0)
        <section class="card mt-4" aria-labelledby="missing-title">
            <h2 id="missing-title" class="font-semibold">{{ __('depreciation.missing.title', ['count' => Display::number($missingCount)]) }}</h2><p class="mt-1 text-sm text-gray-600">{{ __('depreciation.missing.help') }}</p>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($missing as $asset)<li class="flex items-center justify-between gap-3 py-2"><span class="min-w-0">{{ $asset->label() }}<span class="block text-xs text-gray-500">{{ $asset->typeLabel() }}</span></span><a href="{{ route('panel.depreciation.books.create', $asset) }}" class="btn-secondary shrink-0 !px-3 !py-1.5">{{ __('depreciation.missing.put') }}</a></li>@endforeach</ul>
            @if ($missingCount > count($missing))<p class="mt-2 text-xs text-gray-500">{{ __('depreciation.missing.more', ['count' => Display::number($missingCount - count($missing))]) }}</p>@endif
        </section>
    @endif
</x-layouts.panel>
